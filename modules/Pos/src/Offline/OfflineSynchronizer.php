<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Vat\VatRateNotFound;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Pos\Closings\ClosedDayGuard;
use FountainTrade\Pos\Contracts\InvalidSale;
use FountainTrade\Pos\Contracts\InvalidSaleReturn;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Models\OfflineConflict;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleLine;
use FountainTrade\Pos\Models\SaleReturn;
use FountainTrade\Pos\Receipts\ReceiptEmailer;
use FountainTrade\Pos\Returns\ProcessReturn;
use FountainTrade\Pos\Sales\CashDrawerGate;
use FountainTrade\Pos\Sales\Checkout;
use FountainTrade\Pos\Sales\SaleVatDate;
use FountainTrade\Pos\Settings\PosSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class OfflineSynchronizer
{
    public const int WINDOW_HOURS = 12;

    public const int TOLERANCE_MINUTES = 5;

    public function __construct(
        private Checkout $checkout,
        private ProcessReturn $returns,
        private LocationDirectory $locations,
        private TenantDirectory $tenants,
        private VatRateResolver $vatRates,
        private SaleVatDate $vatDates,
        private CashDrawerGate $drawers,
        private ClosedDayGuard $closedDays,
        private AuditLog $audit,
        private ReceiptEmailer $receiptEmails,
        private LocaleResolver $locales,
        private TenantPermissions $permissions,
        private PosSettings $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function sale(Device $device, array $payload, bool $override = false, ?int $resolvedBy = null): SyncResult
    {
        $uuid = (string) $payload['client_uuid'];

        if (($known = $this->knownSale($uuid)) instanceof Sale) {
            return new SyncResult(SyncOutcome::Replayed, sale: $known);
        }

        if (! $override && ($existing = $this->existingConflict($uuid)) instanceof OfflineConflict) {
            return new SyncResult(SyncOutcome::Conflict, conflict: $existing);
        }

        $at = CarbonImmutable::parse((string) $payload['device_completed_at']);
        $number = (string) $payload['receipt_number'];
        $serial = $this->serial($number);

        $problem = $this->saleProblem($device, $payload, $at, $number, $override);
        $vatAt = $this->implausible($device, $at) ? CarbonImmutable::now() : $at;

        if ($problem !== null) {
            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Sale, $payload, $problem[0], $problem[1], $override);
        }

        $flags = [];

        if ($serial > $device->last_receipt_serial + 1) {
            $flags[] = OfflineFlag::SequenceGap;
        }

        if ($payload['payment_method'] === PaymentMethod::Cash->value && ! $this->cashSessionOpen($device->location_id)) {
            $flags[] = OfflineFlag::CashNotRecorded;
        }

        $completedAt = $this->effectiveTime($device, $at);

        if ($completedAt === null) {
            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Sale, $payload, ConflictReason::ClosedDay, 'no_open_day', $override);
        }

        $input = new OfflineSaleInput(
            deviceId: $device->id,
            clientUuid: $uuid,
            deviceSequence: (int) $payload['device_sequence'],
            receiptNumber: $number,
            receiptToken: (string) $payload['receipt_token'],
            deviceCompletedAt: $this->storable($at),
            completedAt: $completedAt,
            vatAt: $vatAt,
            flags: $flags,
        );

        try {
            $this->checkout->complete(
                locationId: $device->location_id,
                customerId: isset($payload['customer_id']) ? (int) $payload['customer_id'] : null,
                paymentMethod: PaymentMethod::from((string) $payload['payment_method']),
                cashReceived: isset($payload['cash_received']) ? (string) $payload['cash_received'] : null,
                note: isset($payload['note']) ? (string) $payload['note'] : null,
                actorId: $device->paired_by,
                lines: $payload['lines'],
                offline: $input,
            );
        } catch (VatRateNotFound $missing) {
            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Sale, $payload, ConflictReason::UnknownVatRate, null, $override);
        } catch (InvalidSale $invalid) {
            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Sale, $payload, ConflictReason::InvalidSale, $invalid->reason, $override);
        } catch (InactiveLocation|ProductNotInCatalog|InvalidStockMovement|StockQuantityOverflow) {
            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Sale, $payload, ConflictReason::InvalidSale, 'stock_rejected', $override);
        } catch (UniqueConstraintViolationException $violation) {
            $raced = $this->knownSale($uuid);

            if ($raced instanceof Sale) {
                return new SyncResult(SyncOutcome::Replayed, sale: $raced);
            }

            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Sale, $payload, ConflictReason::ReceiptNumberConflict, null, $override);
        }

        $this->advance($device, $serial, $payload);

        $sale = $this->knownSale($uuid);

        if ($sale instanceof Sale) {
            $this->emailReceipt($sale, $device, $payload['receipt_email'] ?? null, $resolvedBy ?? $device->paired_by);
        }

        return new SyncResult(SyncOutcome::Created, sale: $sale);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function saleReturn(Device $device, array $payload, bool $override = false): SyncResult
    {
        $uuid = (string) $payload['client_uuid'];

        if (($known = $this->knownReturn($uuid)) instanceof SaleReturn) {
            return new SyncResult(SyncOutcome::Replayed, saleReturn: $known);
        }

        if (! $override && ($existing = $this->existingConflict($uuid)) instanceof OfflineConflict) {
            return new SyncResult(SyncOutcome::Conflict, conflict: $existing);
        }

        $at = CarbonImmutable::parse((string) $payload['device_completed_at']);
        $number = (string) $payload['receipt_number'];
        $serial = $this->serial($number);

        $sale = Sale::query()
            ->where('client_uuid', (string) $payload['sale_client_uuid'])
            ->where('device_id', $device->id)
            ->first();

        if (! $sale instanceof Sale) {
            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Return, $payload, ConflictReason::UnknownSale, null, $override);
        }

        $problem = $this->timeAndNumberProblem($device, $at, $number, $uuid, $sale->location_id, $override);

        if ($problem !== null) {
            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Return, $payload, $problem[0], $problem[1], $override);
        }

        $flags = $serial > $device->last_receipt_serial + 1 ? [OfflineFlag::SequenceGap] : [];
        $returnedAt = $this->effectiveTime($device, $at);

        if ($returnedAt === null) {
            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Return, $payload, ConflictReason::ClosedDay, 'no_open_day', $override);
        }

        $input = new OfflineReturnInput(
            deviceId: $device->id,
            clientUuid: $uuid,
            deviceSequence: (int) $payload['device_sequence'],
            receiptNumber: $number,
            deviceCompletedAt: $this->storable($at),
            returnedAt: $returnedAt,
            flags: $flags,
        );
        $refundMethod = isset($payload['refund_method']) ? PaymentMethod::tryFrom((string) $payload['refund_method']) : null;
        $reason = isset($payload['reason']) ? (string) $payload['reason'] : null;

        try {
            if ($payload['type'] === 'storno') {
                $this->returns->storno($sale->id, $refundMethod, $reason, $device->paired_by, $input);
            } else {
                $this->returns->partial($sale->id, $this->returnLines($sale, $payload['lines']), $refundMethod, $reason, $device->paired_by, $input);
            }
        } catch (InvalidSaleReturn $invalid) {
            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Return, $payload, ConflictReason::InvalidReturn, $invalid->reason, $override);
        } catch (InactiveLocation|ProductNotInCatalog|InvalidStockMovement|StockQuantityOverflow) {
            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Return, $payload, ConflictReason::InvalidReturn, 'stock_rejected', $override);
        } catch (UniqueConstraintViolationException $violation) {
            $raced = $this->knownReturn($uuid);

            if ($raced instanceof SaleReturn) {
                return new SyncResult(SyncOutcome::Replayed, saleReturn: $raced);
            }

            $this->advance($device, $serial, $payload);

            return $this->conflict($device, ConflictKind::Return, $payload, ConflictReason::ReceiptNumberConflict, null, $override);
        }

        $this->advance($device, $serial, $payload);

        return new SyncResult(SyncOutcome::Created, saleReturn: $this->knownReturn($uuid));
    }

    public function accept(OfflineConflict $conflict, ?int $actorId): ?SyncResult
    {
        return DB::transaction(function () use ($conflict, $actorId): ?SyncResult {
            $locked = $this->lockPending($conflict);

            if ($locked === null) {
                return null;
            }

            $device = Device::query()->whereKey($locked->device_id)->firstOrFail();
            $payload = $locked->payload;

            $result = $locked->kind === ConflictKind::Sale
                ? $this->sale($device, $payload, true, $actorId)
                : $this->saleReturn($device, $payload, true);

            if ($result->outcome === SyncOutcome::Conflict) {
                return $result;
            }

            $this->close($locked, $actorId, 'pos.offline.conflict_accepted', [
                'status' => ConflictStatus::Accepted,
                'sale_id' => $result->sale?->id,
                'return_id' => $result->saleReturn?->id,
            ]);

            return $result;
        });
    }

    public function reject(OfflineConflict $conflict, ?int $actorId, ?string $note): bool
    {
        return DB::transaction(function () use ($conflict, $actorId, $note): bool {
            $locked = $this->lockPending($conflict);

            if ($locked === null) {
                return false;
            }

            $this->close($locked, $actorId, 'pos.offline.conflict_rejected', [
                'status' => ConflictStatus::Rejected,
                'resolution_note' => $note === null ? null : mb_substr($note, 0, 255),
            ]);

            return true;
        });
    }

    private function lockPending(OfflineConflict $conflict): ?OfflineConflict
    {
        $locked = OfflineConflict::query()->lockForUpdate()->find($conflict->id);

        return $locked instanceof OfflineConflict && $locked->status === ConflictStatus::Pending ? $locked : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function close(OfflineConflict $locked, ?int $actorId, string $action, array $attributes): void
    {
        $locked->update([
            ...$attributes,
            'payload' => $this->withoutToken($locked->payload),
            'resolved_by' => $actorId,
            'resolved_at' => now(),
        ]);

        $this->record($action, $locked, $actorId);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{0: ConflictReason, 1: string|null}|null
     */
    private function saleProblem(Device $device, array $payload, CarbonImmutable $at, string $number, bool $override): ?array
    {
        $location = $this->locations->find($device->location_id);

        if ($location === null || ! $location->active) {
            return [ConflictReason::InvalidLocation, null];
        }

        $problem = $this->timeAndNumberProblem($device, $at, $number, (string) $payload['client_uuid'], $device->location_id, $override);

        if ($problem !== null) {
            return $problem;
        }

        if (Sale::query()->where('receipt_token', (string) $payload['receipt_token'])->exists()) {
            return [ConflictReason::TokenCollision, null];
        }

        if (! $override && $this->manualLineForbidden($device, $payload['lines'])) {
            return [ConflictReason::InvalidSale, 'manual_line_forbidden'];
        }

        $tenant = $this->tenants->find($device->tenant_id);

        if ($tenant !== null) {
            $date = $this->vatDates->at($device->tenant_id, $this->implausible($device, $at) ? CarbonImmutable::now() : $at);

            foreach ($payload['lines'] as $line) {
                if ($this->vatRates->find($tenant->summary->countryCode, (string) $line['vat_rate_code'], $date) === null) {
                    return [ConflictReason::UnknownVatRate, (string) $line['vat_rate_code']];
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function manualLineForbidden(Device $device, array $lines): bool
    {
        $hasManualLine = false;

        foreach ($lines as $line) {
            if (trim((string) ($line['product_sku'] ?? '')) === '') {
                $hasManualLine = true;

                break;
            }
        }

        if (! $hasManualLine) {
            return false;
        }

        $user = $device->paired_by === null ? null : User::query()->find($device->paired_by);

        if (! $user instanceof User || ! $this->permissions->allows($user, 'pos.sales.manual-line')) {
            return true;
        }

        return $this->settings->enabled(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL)
            && ! $this->permissions->allows($user, 'pos.sales.approve-manual-line');
    }

    /**
     * @return array{0: ConflictReason, 1: string|null}|null
     */
    private function timeAndNumberProblem(Device $device, CarbonImmutable $at, string $number, string $uuid, int $locationId, bool $override): ?array
    {
        $numberTaken = Sale::query()->where('receipt_number', $number)->where(static fn ($query) => $query->whereNull('client_uuid')->orWhere('client_uuid', '!=', $uuid))->exists()
            || SaleReturn::query()->where('receipt_number', $number)->where(static fn ($query) => $query->whereNull('client_uuid')->orWhere('client_uuid', '!=', $uuid))->exists();

        if ($numberTaken) {
            return [ConflictReason::ReceiptNumberConflict, null];
        }

        if (! $override) {
            if ($at->greaterThan(CarbonImmutable::now()->addMinutes(self::TOLERANCE_MINUTES))) {
                return [ConflictReason::ClockInFuture, null];
            }

            $window = $this->windowProblem($device, $at);

            if ($window !== null) {
                return [$window, null];
            }

            if ($this->closedDays->isClosed($locationId, $at)) {
                return [ConflictReason::ClosedDay, null];
            }
        }

        return null;
    }

    private function windowProblem(Device $device, CarbonImmutable $at): ?ConflictReason
    {
        $started = $device->session_started_at;
        $anchor = $device->session_anchor_at;

        if ($started === null || $anchor === null) {
            return null;
        }

        if ($at->greaterThanOrEqualTo($started->toImmutable()->subMinutes(self::TOLERANCE_MINUTES))) {
            return null;
        }

        if ($at->lessThan($anchor->toImmutable()->subHours(self::WINDOW_HOURS))) {
            return ConflictReason::ClockInPast;
        }

        return $at->greaterThan($anchor->toImmutable()->addHours(self::WINDOW_HOURS)) ? ConflictReason::OfflineWindowExceeded : null;
    }

    private function storable(CarbonImmutable $at): CarbonImmutable
    {
        $min = CarbonImmutable::createFromTimestampUTC(1);
        $max = CarbonImmutable::createFromTimestampUTC(2147483647);

        return $at->lessThan($min) ? $min : ($at->greaterThan($max) ? $max : $at);
    }

    private function implausible(Device $device, CarbonImmutable $at): bool
    {
        return $at->greaterThan(CarbonImmutable::now()) || $this->windowProblem($device, $at) === ConflictReason::ClockInPast;
    }

    private function effectiveTime(Device $device, CarbonImmutable $at): ?CarbonImmutable
    {
        if ($this->implausible($device, $at) || $this->closedDays->isClosed($device->location_id, $at)) {
            return $this->closedDays->firstOpenInstant($device->location_id, CarbonImmutable::now());
        }

        return $at;
    }

    private function cashSessionOpen(int $locationId): bool
    {
        return $this->drawers->isOpen($locationId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function advance(Device $device, int $serial, array $payload): void
    {
        $device->forceFill([
            'last_receipt_serial' => max($device->last_receipt_serial, $serial),
            'last_device_sequence' => max($device->last_device_sequence, (int) $payload['device_sequence']),
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withoutToken(array $payload): array
    {
        unset($payload['receipt_token'], $payload['receipt_email']);

        return $payload;
    }

    private function emailReceipt(Sale $sale, Device $device, mixed $address, ?int $actorId): void
    {
        try {
            $this->receiptEmails->sendIfRequested($sale->id, $address, $actorId, 'offline', $this->locales->forTenant((string) $device->tenant_id));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function serial(string $receiptNumber): int
    {
        return (int) substr($receiptNumber, (int) strrpos($receiptNumber, '-') + 1);
    }

    /**
     * @param  list<array{line_no: int|string, quantity: string}>  $lines
     * @return list<array{sale_line_id: int, quantity: string}>
     */
    private function returnLines(Sale $sale, array $lines): array
    {
        $ids = SaleLine::query()->where('sale_id', $sale->id)->orderBy('id')->pluck('id')->values()->all();
        $mapped = [];

        foreach ($lines as $line) {
            $id = $ids[((int) $line['line_no']) - 1] ?? 0;
            $mapped[] = ['sale_line_id' => (int) $id, 'quantity' => (string) $line['quantity']];
        }

        return $mapped;
    }

    /**
     * @phpstan-impure
     */
    private function knownSale(string $uuid): ?Sale
    {
        return Sale::query()->with('lines')->where('client_uuid', $uuid)->first();
    }

    /**
     * @phpstan-impure
     */
    private function knownReturn(string $uuid): ?SaleReturn
    {
        return SaleReturn::query()->with('lines')->where('client_uuid', $uuid)->first();
    }

    private function existingConflict(string $uuid): ?OfflineConflict
    {
        return OfflineConflict::query()->where('client_uuid', $uuid)->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function conflict(Device $device, ConflictKind $kind, array $payload, ConflictReason $reason, ?string $detail, bool $override): SyncResult
    {
        $uuid = (string) $payload['client_uuid'];
        $existing = $this->existingConflict($uuid);

        if ($existing instanceof OfflineConflict) {
            if ($override) {
                $existing->update(['reason' => $reason, 'detail' => $detail]);
            }

            return new SyncResult(SyncOutcome::Conflict, conflict: $existing);
        }

        try {
            $conflict = OfflineConflict::query()->create([
                'device_id' => $device->id,
                'location_id' => $device->location_id,
                'kind' => $kind,
                'client_uuid' => $uuid,
                'device_sequence' => (int) $payload['device_sequence'],
                'reason' => $reason,
                'detail' => $detail === null ? null : mb_substr($detail, 0, 255),
                'payload' => $payload,
                'status' => ConflictStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException $violation) {
            $conflict = $this->existingConflict($uuid);

            if (! $conflict instanceof OfflineConflict) {
                throw $violation;
            }

            return new SyncResult(SyncOutcome::Conflict, conflict: $conflict);
        }

        $this->record('pos.offline.conflict_recorded', $conflict, null);

        return new SyncResult(SyncOutcome::Conflict, conflict: $conflict);
    }

    private function record(string $action, OfflineConflict $conflict, ?int $actorId): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $conflict->tenant_id,
            actorId: $actorId,
            subjectType: 'pos_offline_conflict',
            subjectId: $conflict->id,
            context: [
                'kind' => $conflict->kind->value,
                'reason' => $conflict->reason->value,
                'device_id' => $conflict->device_id,
                'client_uuid' => $conflict->client_uuid,
            ],
            occurredAt: now()->toImmutable(),
        ));
    }
}

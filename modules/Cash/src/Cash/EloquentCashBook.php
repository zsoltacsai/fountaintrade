<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Cash;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashDailySummaryData;
use FountainTrade\Cash\Contracts\CashLimits;
use FountainTrade\Cash\Contracts\CashMovementData;
use FountainTrade\Cash\Contracts\CashMovementType;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Contracts\CashRegisterData;
use FountainTrade\Cash\Contracts\CashSessionData;
use FountainTrade\Cash\Contracts\CashSessionStatus;
use FountainTrade\Cash\Contracts\CashSessionSummaryData;
use FountainTrade\Cash\Events\CashMovementRecorded;
use FountainTrade\Cash\Events\CashRegisterCreated;
use FountainTrade\Cash\Events\CashSessionClosed;
use FountainTrade\Cash\Events\CashSessionOpened;
use FountainTrade\Cash\Models\CashMovement;
use FountainTrade\Cash\Models\CashRegister;
use FountainTrade\Cash\Models\CashSession;
use FountainTrade\Cash\Support\CashGate;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\UnknownCurrency;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class EloquentCashBook implements CashBook
{
    public function __construct(
        private LocationDirectory $locations,
        private LoggerInterface $logger,
        private TenantContext $tenantContext,
        private CashGate $gate,
    ) {}

    public function registers(): array
    {
        if (! $this->gate->enabled()) {
            return [];
        }

        return array_values(CashRegister::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (CashRegister $register): CashRegisterData => $register->toData())
            ->all());
    }

    public function register(int|string $id): ?CashRegisterData
    {
        if (! $this->gate->enabled()) {
            return null;
        }

        return CashRegister::query()->find($id)?->toData();
    }

    public function createRegister(int $locationId, string $name, string $currencyCode, ?int $actorId): CashRegisterData
    {
        $this->gate->authorize(CashGate::MANAGE_REGISTERS);

        $location = $this->locations->find($locationId);

        if ($location === null || ! $location->active) {
            throw CashOperationRejected::unknownLocation();
        }

        try {
            Currency::of($currencyCode);
        } catch (UnknownCurrency) {
            throw CashOperationRejected::invalidCurrency();
        }

        if (CashRegister::query()->where('location_id', $locationId)->exists()) {
            throw CashOperationRejected::registerExists();
        }

        $connection = DB::connection();

        try {
            $register = $connection->transaction(function () use ($connection, $locationId, $name, $currencyCode, $actorId): CashRegister {
                $register = CashRegister::query()->create([
                    'location_id' => $locationId,
                    'name' => $name,
                    'currency_code' => $currencyCode,
                    'active' => true,
                ]);

                $connection->afterCommit(static fn () => event(new CashRegisterCreated(
                    tenantId: $register->tenant_id,
                    registerId: $register->id,
                    locationId: $register->location_id,
                    name: $register->name,
                    currencyCode: $register->currency_code,
                    actorId: $actorId,
                    occurredAt: $register->created_at?->toImmutable() ?? now()->toImmutable(),
                )));

                return $register;
            });
        } catch (UniqueConstraintViolationException) {
            throw CashOperationRejected::registerExists();
        }

        return $register->toData();
    }

    public function current(int $registerId): ?CashSessionData
    {
        if (! $this->gate->enabled()) {
            return null;
        }

        return CashSession::query()
            ->where('register_id', $registerId)
            ->where('status', CashSessionStatus::Open)
            ->first()
            ?->toData();
    }

    public function sessions(int $limit = 20): array
    {
        if (! $this->gate->enabled()) {
            return [];
        }

        Gate::authorize(CashGate::VIEW);

        return array_values(CashSession::query()
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(static fn (CashSession $session): CashSessionData => $session->toData())
            ->all());
    }

    public function session(int|string $id): ?CashSessionData
    {
        if (! $this->gate->enabled()) {
            return null;
        }

        Gate::authorize(CashGate::VIEW);

        return CashSession::query()->find($id)?->toData();
    }

    public function movements(?int $sessionId = null, int $limit = 20): array
    {
        if (! $this->gate->enabled()) {
            return [];
        }

        Gate::authorize(CashGate::VIEW);

        $query = CashMovement::query()->with('session.register')->orderByDesc('occurred_at')->orderByDesc('id');

        if ($sessionId !== null) {
            $query->where('session_id', $sessionId);
        }

        return array_values($query
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(static fn (CashMovement $movement): CashMovementData => $movement->toData(
                $movement->session->register->currency_code,
            ))
            ->all());
    }

    public function open(int $registerId, string $openingFloat, ?int $actorId): CashSessionData
    {
        $this->gate->authorize(CashGate::MANAGE);

        $connection = DB::connection();

        $session = $connection->transaction(function () use ($connection, $registerId, $openingFloat, $actorId): CashSession {
            $register = CashRegister::query()->whereKey($registerId)->lockForUpdate()->first();

            if ($register === null || ! $register->active) {
                throw CashOperationRejected::unknownRegister();
            }

            $location = $this->locations->find($register->location_id);

            if ($location === null || ! $location->active) {
                throw CashOperationRejected::unknownLocation();
            }

            if (CashSession::query()
                ->where('register_id', $register->id)
                ->where('status', CashSessionStatus::Open)
                ->exists()) {
                throw CashOperationRejected::sessionAlreadyOpen();
            }

            $opening = $this->amount($openingFloat, $register->currency_code, allowZero: true);

            $session = CashSession::query()->create([
                'register_id' => $register->id,
                'status' => CashSessionStatus::Open,
                'opening_float' => $opening->minorAmount(),
                'expected_cash' => $opening->minorAmount(),
                'opened_by' => $actorId,
                'opened_at' => now(),
            ]);

            $connection->afterCommit(static fn () => event(new CashSessionOpened(
                tenantId: $session->tenant_id,
                sessionId: $session->id,
                registerId: $session->register_id,
                openingFloat: $session->opening_float,
                actorId: $actorId,
                occurredAt: $session->opened_at->toImmutable(),
            )));

            return $session;
        });

        return $session->toData();
    }

    public function close(int $sessionId, string $countedCash, ?int $actorId, ?string $note = null): CashSessionData
    {
        $this->gate->authorize(CashGate::MANAGE);

        $note = $note === null ? null : trim($note);
        $note = $note === '' ? null : $note;

        $connection = DB::connection();

        $session = $connection->transaction(function () use ($connection, $sessionId, $countedCash, $actorId, $note): CashSession {
            $session = CashSession::query()->whereKey($sessionId)->lockForUpdate()->first();

            if ($session === null) {
                throw CashOperationRejected::unknownSession();
            }

            if ($session->status !== CashSessionStatus::Open) {
                throw CashOperationRejected::sessionClosed();
            }

            $register = CashRegister::query()->find($session->register_id);

            if ($register === null) {
                throw CashOperationRejected::unknownRegister();
            }

            $counted = $this->amount($countedCash, $register->currency_code, allowZero: true);
            $expected = $this->expectedCash($session);
            $difference = $counted->minus($expected);

            if (! $difference->isZero() && $note === null && ! Gate::allows(CashGate::APPROVE_DIFFERENCE)) {
                throw CashOperationRejected::justificationRequired();
            }

            $session->status = CashSessionStatus::Closed;
            $session->expected_cash = $expected->minorAmount();
            $session->counted_cash = $counted->minorAmount();
            $session->difference = $difference->minorAmount();
            $session->closing_note = $note;
            $session->closed_by = $actorId;
            $session->closed_at = now();
            $session->save();

            $connection->afterCommit(static fn () => event(new CashSessionClosed(
                tenantId: $session->tenant_id,
                sessionId: $session->id,
                registerId: $session->register_id,
                expectedCash: (int) $session->expected_cash,
                countedCash: (int) $session->counted_cash,
                difference: (int) $session->difference,
                actorId: $actorId,
                occurredAt: $session->closed_at->toImmutable(),
            )));

            return $session;
        });

        return $session->toData();
    }

    public function recordMovement(int $sessionId, CashMovementType $type, string $amount, ?string $note, ?int $actorId, ?string $reference = null, ?CarbonImmutable $occurredAt = null, ?string $operationKey = null): CashMovementData
    {
        $this->gate->authorize(CashGate::MANAGE);

        return $this->persistMovement($sessionId, $type, $amount, $note, $actorId, $reference, $occurredAt, $operationKey);
    }

    public function recordSale(int $locationId, string $amount, string $reference, ?int $actorId, ?CarbonImmutable $occurredAt = null): ?CashMovementData
    {
        if (! $this->gate->enabledForPos()) {
            return null;
        }

        $register = $this->activeRegisterAt($locationId);

        if ($register === null) {
            $this->logger->warning('cash.sale_movement_skipped', [
                'tenant_id' => $this->currentTenantId(),
                'location_id' => $locationId,
                'sale_id' => $this->saleIdFromReference($reference),
                'reason' => 'no_active_register',
            ]);

            return null;
        }

        $existing = $this->movementByReference(CashMovementType::Sale, $reference, $register->currency_code);

        if ($existing !== null) {
            return $existing;
        }

        $session = CashSession::query()
            ->where('register_id', $register->id)
            ->where('status', CashSessionStatus::Open)
            ->first();

        if ($session === null) {
            throw CashOperationRejected::noOpenSession();
        }

        return $this->persistPosMovement($session->id, CashMovementType::Sale, $amount, 'POS sale '.$reference, $actorId, $reference, $occurredAt, $register->currency_code);
    }

    public function recordRefund(int $locationId, string $amount, string $reference, ?int $actorId): ?CashMovementData
    {
        if (! $this->gate->enabledForPos()) {
            return null;
        }

        $register = $this->activeRegisterAt($locationId);

        if ($register === null) {
            $this->logger->warning('cash.refund_movement_skipped', [
                'tenant_id' => $this->currentTenantId(),
                'location_id' => $locationId,
                'reference' => $reference,
                'reason' => 'no_active_register',
            ]);

            return null;
        }

        $existing = $this->movementByReference(CashMovementType::Out, $reference, $register->currency_code);

        if ($existing !== null) {
            return $existing;
        }

        $session = CashSession::query()
            ->where('register_id', $register->id)
            ->where('status', CashSessionStatus::Open)
            ->first();

        if ($session === null) {
            throw CashOperationRejected::noOpenSession();
        }

        return $this->persistPosMovement($session->id, CashMovementType::Out, $amount, 'POS return '.$reference, $actorId, $reference, null, $register->currency_code);
    }

    public function dailySummary(CarbonImmutable $date, ?int $locationId = null): CashDailySummaryData
    {
        return $this->rangeSummary($date, $date, $locationId);
    }

    public function rangeSummary(CarbonImmutable $from, CarbonImmutable $to, ?int $locationId = null): CashDailySummaryData
    {
        return $this->windowSummary(
            $from->startOfDay(),
            CarbonImmutable::createFromFormat('!Y-m-d', $to->toDateString(), $to->getTimezone())->addDay()->startOfDay(),
            $locationId,
        );
    }

    public function windowSummary(CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?int $locationId = null): CashDailySummaryData
    {
        if (! $this->gate->enabledForPos()) {
            return $this->emptySummary();
        }

        $storage = (string) config('app.timezone');
        $start = $startsAt->setTimezone($storage);
        $end = $endsAt->setTimezone($storage);

        $registersQuery = CashRegister::query();

        if ($locationId !== null) {
            $registersQuery->where('location_id', $locationId);
        }

        $registers = $registersQuery->get()->keyBy('id');

        if ($registers->isEmpty()) {
            return $this->emptySummary();
        }

        $sessions = CashSession::query()
            ->whereIn('register_id', $registers->keys()->all())
            ->where('opened_at', '<', $end)
            ->where(static function (Builder $query) use ($start): void {
                $query->whereNull('closed_at')
                    ->orWhere('closed_at', '>=', $start);
            })
            ->orderBy('opened_at')
            ->orderBy('id')
            ->get();

        $sessionIds = $sessions->pluck('id')->all();
        $cashSalesTotal = 0;
        $cashInTotal = 0;
        $cashOutTotal = 0;
        $before = [];
        $windowNet = [];

        if ($sessionIds !== []) {
            foreach (CashMovement::query()
                ->whereIn('session_id', $sessionIds)
                ->where('occurred_at', '<', $start)
                ->selectRaw('session_id, SUM(amount) as total')
                ->groupBy('session_id')
                ->get() as $row) {
                $before[(int) $row->getAttribute('session_id')] = (int) $row->getAttribute('total');
            }

            foreach (CashMovement::query()
                ->whereIn('session_id', $sessionIds)
                ->where('occurred_at', '>=', $start)
                ->where('occurred_at', '<', $end)
                ->selectRaw('session_id, type, SUM(amount) as total')
                ->groupBy('session_id', 'type')
                ->get() as $row) {
                $total = (int) $row->getAttribute('total');
                $sessionId = (int) $row->getAttribute('session_id');
                $windowNet[$sessionId] = ($windowNet[$sessionId] ?? 0) + $total;

                match ($row->type) {
                    CashMovementType::Sale => $cashSalesTotal += $total,
                    CashMovementType::In => $cashInTotal += $total,
                    CashMovementType::Out => $cashOutTotal += abs($total),
                };
            }
        }

        $openSessionCount = 0;
        $closedSessionCount = 0;
        $countedCashTotal = 0;
        $differenceTotal = 0;
        $firstByRegister = [];
        $latestByRegister = [];
        $sessionSummaries = [];

        foreach ($sessions as $session) {
            $register = $registers->get($session->register_id);

            if ($register === null) {
                continue;
            }

            $opening = $session->opening_float + ($before[$session->id] ?? 0);
            $closing = $opening + ($windowNet[$session->id] ?? 0);

            $firstByRegister[$register->id] ??= $opening;
            $latestByRegister[$register->id] = $closing;

            if ($session->closed_at !== null && $session->closed_at >= $start && $session->closed_at < $end) {
                $closedSessionCount++;
                $countedCashTotal += (int) ($session->counted_cash ?? 0);
                $differenceTotal += (int) ($session->difference ?? 0);
            } else {
                $openSessionCount++;
            }

            $sessionSummaries[] = new CashSessionSummaryData(
                sessionId: $session->id,
                registerId: $register->id,
                registerName: $register->name,
                locationId: $register->location_id,
                status: $session->status,
                openingFloat: $session->opening_float,
                expectedCash: $session->expected_cash,
                countedCash: $session->counted_cash,
                difference: $session->difference,
                openedAt: $session->opened_at->toImmutable(),
                closedAt: $session->closed_at?->toImmutable(),
            );
        }

        return new CashDailySummaryData(
            sessionCount: count($sessionSummaries),
            openSessionCount: $openSessionCount,
            closedSessionCount: $closedSessionCount,
            openingFloatTotal: array_sum($firstByRegister),
            cashSalesTotal: $cashSalesTotal,
            cashInTotal: $cashInTotal,
            cashOutTotal: $cashOutTotal,
            expectedCashTotal: array_sum($latestByRegister),
            countedCashTotal: $closedSessionCount > 0 ? $countedCashTotal : null,
            differenceTotal: $closedSessionCount > 0 ? $differenceTotal : null,
            sessions: $sessionSummaries,
        );
    }

    private function persistPosMovement(int $sessionId, CashMovementType $type, string $amount, string $note, ?int $actorId, string $reference, ?CarbonImmutable $occurredAt, string $currency): CashMovementData
    {
        try {
            return $this->persistMovement($sessionId, $type, $amount, $note, $actorId, $reference, $occurredAt, null);
        } catch (CashOperationRejected $rejected) {
            $existing = $rejected->reason === 'duplicate_reference' ? $this->movementByReference($type, $reference, $currency) : null;

            if ($existing === null) {
                throw $rejected;
            }

            return $existing;
        }
    }

    private function movementByReference(CashMovementType $type, string $reference, string $currency): ?CashMovementData
    {
        return CashMovement::query()->where('type', $type)->where('reference', $reference)->first()?->toData($currency);
    }

    private function persistMovement(int $sessionId, CashMovementType $type, string $amount, ?string $note, ?int $actorId, ?string $reference, ?CarbonImmutable $occurredAt, ?string $operationKey): CashMovementData
    {
        try {
            return $this->insertMovement($sessionId, $type, $amount, $note, $actorId, $reference, $occurredAt, $operationKey);
        } catch (UniqueConstraintViolationException) {
            $replayed = $operationKey === null ? null : $this->replayedMovement($operationKey, $sessionId, $type, $amount, $note, $reference);

            if ($replayed !== null) {
                return $replayed;
            }

            throw CashOperationRejected::duplicateReference();
        }
    }

    private function replayedMovement(string $operationKey, int $sessionId, CashMovementType $type, string $amount, ?string $note, ?string $reference): ?CashMovementData
    {
        $existing = CashMovement::query()->where('operation_key', $operationKey)->first();

        if ($existing === null) {
            return null;
        }

        $register = CashRegister::query()->whereKey(CashSession::query()->whereKey($existing->session_id)->value('register_id'))->first();
        $currency = $register === null ? 'HUF' : $register->currency_code;

        if (
            $existing->session_id !== $sessionId
            || $existing->type !== $type
            || abs($existing->amount) !== $this->amount($amount, $currency)->minorAmount()
            || $this->blankToNull($existing->note) !== $this->blankToNull($note)
            || $this->blankToNull($existing->reference) !== $this->blankToNull($reference)
        ) {
            throw CashOperationRejected::duplicateOperation();
        }

        return $existing->toData($currency);
    }

    private function blankToNull(?string $value): ?string
    {
        $trimmed = $value === null ? '' : trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function insertMovement(int $sessionId, CashMovementType $type, string $amount, ?string $note, ?int $actorId, ?string $reference, ?CarbonImmutable $occurredAt, ?string $operationKey): CashMovementData
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $sessionId, $type, $amount, $note, $actorId, $reference, $occurredAt, $operationKey): CashMovementData {
            $session = CashSession::query()->whereKey($sessionId)->lockForUpdate()->first();

            if ($session === null) {
                throw CashOperationRejected::unknownSession();
            }

            if ($operationKey !== null) {
                $replayed = $this->replayedMovement($operationKey, $sessionId, $type, $amount, $note, $reference);

                if ($replayed !== null) {
                    return $replayed;
                }
            }

            if ($session->status !== CashSessionStatus::Open) {
                throw CashOperationRejected::sessionClosed();
            }

            $register = CashRegister::query()->find($session->register_id);

            if ($register === null) {
                throw CashOperationRejected::unknownRegister();
            }

            if ($type === CashMovementType::Sale && ($reference === null || trim($reference) === '')) {
                throw CashOperationRejected::referenceRequired();
            }

            if ($reference !== null && CashMovement::query()->where('type', $type)->where('reference', $reference)->exists()) {
                throw CashOperationRejected::duplicateReference();
            }

            $cash = $this->amount($amount, $register->currency_code);

            if ($type === CashMovementType::Out) {
                $cash = $cash->negated();

                if ($session->expected_cash + $cash->minorAmount() < 0) {
                    throw CashOperationRejected::insufficientCash();
                }
            }

            if ($session->expected_cash + $cash->minorAmount() > CashLimits::MAX_MINOR_AMOUNT) {
                throw CashOperationRejected::amountTooLarge();
            }

            $movement = CashMovement::query()->create([
                'session_id' => $session->id,
                'type' => $type,
                'amount' => $cash->minorAmount(),
                'reference' => $reference,
                'operation_key' => $operationKey,
                'note' => $note,
                'actor_id' => $actorId,
                'occurred_at' => $this->movementTime($session, $occurredAt),
            ]);

            $session->expected_cash = $session->expected_cash + $cash->minorAmount();
            $session->save();

            $connection->afterCommit(static fn () => event(new CashMovementRecorded(
                tenantId: $session->tenant_id,
                sessionId: $session->id,
                movementId: $movement->id,
                type: $type,
                amount: $movement->amount,
                reference: $movement->reference,
                actorId: $actorId,
                occurredAt: $movement->occurred_at->toImmutable(),
            )));

            return $movement->toData($register->currency_code);
        });
    }

    private function movementTime(CashSession $session, ?CarbonImmutable $requested): CarbonImmutable
    {
        $now = now()->toImmutable();

        if ($requested === null) {
            return $now;
        }

        $opened = $session->opened_at->toImmutable();

        return $requested->lessThan($opened) ? $opened : ($requested->greaterThan($now) ? $now : $requested);
    }

    private function activeRegisterAt(int $locationId): ?CashRegister
    {
        return CashRegister::query()
            ->where('location_id', $locationId)
            ->where('active', true)
            ->first();
    }

    private function emptySummary(): CashDailySummaryData
    {
        return new CashDailySummaryData(
            sessionCount: 0,
            openSessionCount: 0,
            closedSessionCount: 0,
            openingFloatTotal: 0,
            cashSalesTotal: 0,
            cashInTotal: 0,
            cashOutTotal: 0,
            expectedCashTotal: 0,
            countedCashTotal: null,
            differenceTotal: null,
            sessions: [],
        );
    }

    private function amount(string $major, string $currency, bool $allowZero = false): Money
    {
        try {
            $money = Money::ofMajor(str_replace(',', '.', trim($major)), $currency);
        } catch (Throwable) {
            throw CashOperationRejected::invalidAmount();
        }

        if ($money->isNegative()) {
            throw CashOperationRejected::negativeCash();
        }

        if (! $allowZero && $money->isZero()) {
            throw CashOperationRejected::invalidAmount();
        }

        if ($money->minorAmount() > CashLimits::MAX_MINOR_AMOUNT) {
            throw CashOperationRejected::amountTooLarge();
        }

        return $money;
    }

    private function currentTenantId(): ?int
    {
        $tenantId = $this->tenantContext->currentTenantId();

        return $tenantId === null ? null : (int) $tenantId;
    }

    private function saleIdFromReference(string $reference): int|string
    {
        $trimmed = ltrim($reference, '#');

        return ctype_digit($trimmed) ? (int) $trimmed : $reference;
    }

    private function expectedCash(CashSession $session): Money
    {
        $register = CashRegister::query()->find($session->register_id);
        $currency = $register === null ? 'HUF' : $register->currency_code;

        $sum = (int) CashMovement::query()->where('session_id', $session->id)->sum('amount');

        return Money::ofMinor($session->opening_float + $sum, $currency);
    }
}

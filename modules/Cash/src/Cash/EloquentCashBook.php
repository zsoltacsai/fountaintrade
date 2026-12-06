<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Cash;

use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashDailySummaryData;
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
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Money\UnknownCurrency;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class EloquentCashBook implements CashBook
{
    public function __construct(
        private LocationDirectory $locations,
        private LoggerInterface $logger,
        private TenantContext $tenantContext,
    ) {}

    public function registers(): array
    {
        return array_values(CashRegister::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (CashRegister $register): CashRegisterData => $register->toData())
            ->all());
    }

    public function register(int|string $id): ?CashRegisterData
    {
        return CashRegister::query()->find($id)?->toData();
    }

    public function createRegister(int $locationId, string $name, string $currencyCode, ?int $actorId): CashRegisterData
    {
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

        return $register->toData();
    }

    public function current(int $registerId): ?CashSessionData
    {
        return CashSession::query()
            ->where('register_id', $registerId)
            ->where('status', CashSessionStatus::Open)
            ->first()
            ?->toData();
    }

    public function sessions(int $limit = 20): array
    {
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
        return CashSession::query()->find($id)?->toData();
    }

    public function movements(?int $sessionId = null, int $limit = 20): array
    {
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
        $connection = DB::connection();

        $session = $connection->transaction(function () use ($connection, $registerId, $openingFloat, $actorId): CashSession {
            $register = CashRegister::query()->whereKey($registerId)->lockForUpdate()->first();

            if ($register === null || ! $register->active) {
                throw CashOperationRejected::unknownRegister();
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

    public function close(int $sessionId, string $countedCash, ?int $actorId): CashSessionData
    {
        $connection = DB::connection();

        $session = $connection->transaction(function () use ($connection, $sessionId, $countedCash, $actorId): CashSession {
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

            $session->status = CashSessionStatus::Closed;
            $session->expected_cash = $expected->minorAmount();
            $session->counted_cash = $counted->minorAmount();
            $session->difference = $difference->minorAmount();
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

    public function recordMovement(int $sessionId, CashMovementType $type, string $amount, ?string $note, ?int $actorId, ?string $reference = null): CashMovementData
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $sessionId, $type, $amount, $note, $actorId, $reference): CashMovementData {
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

            $cash = $this->amount($amount, $register->currency_code);

            if ($type === CashMovementType::Out) {
                $cash = $cash->negated();

                if ($session->expected_cash + $cash->minorAmount() < 0) {
                    throw CashOperationRejected::insufficientCash();
                }
            }

            $movement = CashMovement::query()->create([
                'session_id' => $session->id,
                'type' => $type,
                'amount' => $cash->minorAmount(),
                'reference' => $reference,
                'note' => $note,
                'actor_id' => $actorId,
                'occurred_at' => now(),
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

    public function recordSale(int $locationId, string $amount, string $reference, ?int $actorId): ?CashMovementData
    {
        $register = CashRegister::query()
            ->where('location_id', $locationId)
            ->where('active', true)
            ->first();

        if ($register === null) {
            $this->logger->warning('cash.sale_movement_skipped', [
                'tenant_id' => $this->currentTenantId(),
                'location_id' => $locationId,
                'sale_id' => $this->saleIdFromReference($reference),
                'reason' => 'no_active_register',
            ]);

            return null;
        }

        $session = CashSession::query()
            ->where('register_id', $register->id)
            ->where('status', CashSessionStatus::Open)
            ->first();

        if ($session === null) {
            $this->logger->warning('cash.sale_movement_skipped', [
                'tenant_id' => $register->tenant_id,
                'location_id' => $locationId,
                'sale_id' => $this->saleIdFromReference($reference),
                'reason' => 'no_open_session',
            ]);

            return null;
        }

        try {
            return $this->recordMovement($session->id, CashMovementType::Sale, $amount, 'POS sale '.$reference, $actorId, $reference);
        } catch (Throwable $exception) {
            $this->logger->error('cash.sale_movement_failed', [
                'session_id' => $session->id,
                'reference' => $reference,
                'error' => $exception::class,
            ]);

            return null;
        }
    }

    public function recordRefund(int $locationId, string $amount, string $reference, ?int $actorId): ?CashMovementData
    {
        $register = CashRegister::query()
            ->where('location_id', $locationId)
            ->where('active', true)
            ->first();

        if ($register === null) {
            $this->logger->warning('cash.refund_movement_skipped', [
                'tenant_id' => $this->currentTenantId(),
                'location_id' => $locationId,
                'reference' => $reference,
                'reason' => 'no_active_register',
            ]);

            return null;
        }

        $session = CashSession::query()
            ->where('register_id', $register->id)
            ->where('status', CashSessionStatus::Open)
            ->first();

        if ($session === null) {
            throw CashOperationRejected::noOpenSession();
        }

        return $this->recordMovement(
            sessionId: $session->id,
            type: CashMovementType::Out,
            amount: $amount,
            note: 'POS return '.$reference,
            actorId: $actorId,
            reference: $reference,
        );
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
        $storage = (string) config('app.timezone');
        $start = $startsAt->setTimezone($storage);
        $end = $endsAt->setTimezone($storage);

        $registersQuery = CashRegister::query();

        if ($locationId !== null) {
            $registersQuery->where('location_id', $locationId);
        }

        $registers = $registersQuery->get()->keyBy('id');

        if ($registers->isEmpty()) {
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

        $sessions = CashSession::query()
            ->whereIn('register_id', $registers->keys()->all())
            ->where('opened_at', '<', $end)
            ->where(static function (Builder $query) use ($start): void {
                $query->whereNull('closed_at')
                    ->orWhere('closed_at', '>=', $start);
            })
            ->orderBy('id')
            ->get();

        $sessionIds = $sessions->pluck('id')->all();
        $cashSalesTotal = 0;
        $cashInTotal = 0;
        $cashOutTotal = 0;

        if ($sessionIds !== []) {
            foreach (CashMovement::query()
                ->whereIn('session_id', $sessionIds)
                ->where('occurred_at', '>=', $start)
                ->where('occurred_at', '<', $end)
                ->get() as $movement) {
                match ($movement->type) {
                    CashMovementType::Sale => $cashSalesTotal += $movement->amount,
                    CashMovementType::In => $cashInTotal += $movement->amount,
                    CashMovementType::Out => $cashOutTotal += abs($movement->amount),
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

            if (! isset($firstByRegister[$register->id])) {
                $firstByRegister[$register->id] = $session;
            }

            $latestByRegister[$register->id] = $session;

            if ($session->status === CashSessionStatus::Open) {
                $openSessionCount++;
            } else {
                $closedSessionCount++;
                $countedCashTotal += (int) ($session->counted_cash ?? 0);
                $differenceTotal += (int) ($session->difference ?? 0);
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

        $openingFloatTotal = 0;

        foreach ($firstByRegister as $session) {
            $openingFloatTotal += $session->opening_float;
        }

        $expectedCashTotal = 0;

        foreach ($latestByRegister as $session) {
            $expectedCashTotal += $session->expected_cash;
        }

        return new CashDailySummaryData(
            sessionCount: count($sessionSummaries),
            openSessionCount: $openSessionCount,
            closedSessionCount: $closedSessionCount,
            openingFloatTotal: $openingFloatTotal,
            cashSalesTotal: $cashSalesTotal,
            cashInTotal: $cashInTotal,
            cashOutTotal: $cashOutTotal,
            expectedCashTotal: $expectedCashTotal,
            countedCashTotal: $closedSessionCount > 0 ? $countedCashTotal : null,
            differenceTotal: $closedSessionCount > 0 ? $differenceTotal : null,
            sessions: $sessionSummaries,
        );
    }

    private function amount(string $major, string $currency, bool $allowZero = false): Money
    {
        try {
            $money = Money::ofMajor($major, $currency, RoundingRule::HalfUp);
        } catch (Throwable) {
            throw CashOperationRejected::invalidAmount();
        }

        if ($money->isNegative()) {
            throw CashOperationRejected::negativeCash();
        }

        if (! $allowZero && $money->isZero()) {
            throw CashOperationRejected::invalidAmount();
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

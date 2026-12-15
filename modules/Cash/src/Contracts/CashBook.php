<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Contracts;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;

interface CashBook
{
    /**
     * @return list<CashRegisterData>
     *
     * @throws MissingTenantContext
     */
    public function registers(): array;

    /**
     * @throws MissingTenantContext
     */
    public function register(int|string $id): ?CashRegisterData;

    /**
     * @throws CashOperationRejected
     * @throws MissingTenantContext
     */
    public function createRegister(int $locationId, string $name, string $currencyCode, ?int $actorId): CashRegisterData;

    /**
     * @throws MissingTenantContext
     */
    public function current(int $registerId): ?CashSessionData;

    /**
     * @return list<CashSessionData>
     *
     * @throws MissingTenantContext
     */
    public function sessions(int $limit = 20): array;

    /**
     * @throws MissingTenantContext
     */
    public function session(int|string $id): ?CashSessionData;

    /**
     * @return list<CashMovementData>
     *
     * @throws MissingTenantContext
     */
    public function movements(?int $sessionId = null, int $limit = 20): array;

    /**
     * @throws CashOperationRejected
     * @throws MissingTenantContext
     */
    public function open(int $registerId, string $openingFloat, ?int $actorId): CashSessionData;

    /**
     * @throws CashOperationRejected
     * @throws MissingTenantContext
     */
    public function close(int $sessionId, string $countedCash, ?int $actorId, ?string $note = null): CashSessionData;

    /**
     * @throws CashOperationRejected
     * @throws MissingTenantContext
     */
    public function recordMovement(int $sessionId, CashMovementType $type, string $amount, ?string $note, ?int $actorId, ?string $reference = null, ?CarbonImmutable $occurredAt = null, ?string $operationKey = null): CashMovementData;

    /**
     * @throws CashOperationRejected
     * @throws MissingTenantContext
     */
    public function recordSale(int $locationId, string $amount, string $reference, ?int $actorId, ?CarbonImmutable $occurredAt = null): ?CashMovementData;

    /**
     * @throws CashOperationRejected
     * @throws MissingTenantContext
     */
    public function recordRefund(int $locationId, string $amount, string $reference, ?int $actorId): ?CashMovementData;

    /**
     * @throws MissingTenantContext
     */
    public function dailySummary(CarbonImmutable $date, ?int $locationId = null): CashDailySummaryData;

    /**
     * @throws MissingTenantContext
     */
    public function rangeSummary(CarbonImmutable $from, CarbonImmutable $to, ?int $locationId = null): CashDailySummaryData;

    /**
     * @throws MissingTenantContext
     */
    public function windowSummary(CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?int $locationId = null): CashDailySummaryData;
}

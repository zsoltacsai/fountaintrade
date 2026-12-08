<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

use Carbon\CarbonImmutable;

interface TenantLifecycle
{
    public const string ACTION_PREFIX = 'tenant.';

    public function requestExport(int $tenantId, int $userId): TenantLifecycleRequestData;

    public function requestDeletion(int $tenantId, int $userId): TenantLifecycleRequestData;

    public function cancelDeletion(int $tenantId, int $userId): bool;

    public function pendingDeletion(int $tenantId): ?TenantLifecycleRequestData;

    /**
     * @return list<TenantLifecycleRequestData>
     */
    public function forTenant(int $tenantId): array;

    public function find(int $tenantId, int $requestId): ?TenantLifecycleRequestData;

    public function exportContents(int $tenantId, int $requestId): ?string;

    public function buildExport(int $tenantId, int $requestId): void;

    /**
     * @return list<int>
     */
    public function purgeDue(?CarbonImmutable $now = null): array;

    public function pruneExports(?CarbonImmutable $now = null): int;
}

<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

interface TenantDirectory
{
    public function paginate(?string $search, ?TenantStatus $status): TenantPage;

    public function find(int $tenantId): ?TenantDetail;

    public function stats(): TenantStats;

    public function changeStatus(int $tenantId, TenantStatus $status, ?int $actorId): void;
}

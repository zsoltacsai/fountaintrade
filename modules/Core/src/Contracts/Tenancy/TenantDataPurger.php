<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

interface TenantDataPurger
{
    public const string TAG = 'core.tenancy.data-purgers';

    public function module(): string;

    public function purge(int $tenantId): int;
}

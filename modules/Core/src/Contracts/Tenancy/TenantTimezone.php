<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

interface TenantTimezone
{
    public const string DEFAULT = 'Europe/Budapest';

    public function current(): string;

    public function forTenant(int $tenantId): string;

    public function isValid(string $identifier): bool;
}

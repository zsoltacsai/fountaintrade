<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

interface TenantDefaultCountry
{
    public const string SETTING = 'default_country';

    public const string FALLBACK = 'HU';

    public function current(): string;

    public function forTenant(int $tenantId): string;
}

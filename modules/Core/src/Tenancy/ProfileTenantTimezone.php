<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use DateTimeZone;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Core\Models\TenantProfile;

final class ProfileTenantTimezone implements TenantTimezone
{
    /** @var array<string, true>|null */
    private static ?array $known = null;

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function current(): string
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || ! ctype_digit($tenantId)) {
            return self::DEFAULT;
        }

        return $this->forTenant((int) $tenantId);
    }

    public function forTenant(int $tenantId): string
    {
        $stored = TenantProfile::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->value('timezone');

        return is_string($stored) && $this->isValid($stored) ? $stored : self::DEFAULT;
    }

    public function isValid(string $identifier): bool
    {
        self::$known ??= array_fill_keys(DateTimeZone::listIdentifiers(DateTimeZone::ALL), true);

        return isset(self::$known[$identifier]);
    }
}

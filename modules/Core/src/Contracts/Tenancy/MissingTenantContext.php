<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

use RuntimeException;

final class MissingTenantContext extends RuntimeException
{
    public static function forModel(string $model): self
    {
        return new self(sprintf('No active tenant context while accessing tenant-scoped model [%s].', $model));
    }

    public static function forEntitlements(): self
    {
        return new self('No active tenant context while resolving tenant entitlements.');
    }

    public static function mismatchedTenant(string $model, string $activeTenantId, string $givenTenantId): self
    {
        return new self(sprintf(
            'Tenant-scoped model [%s] cannot use tenant [%s] while tenant [%s] is active.',
            $model,
            $givenTenantId,
            $activeTenantId,
        ));
    }
}

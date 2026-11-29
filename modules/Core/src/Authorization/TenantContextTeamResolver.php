<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Spatie\Permission\Contracts\PermissionsTeamResolver;

final class TenantContextTeamResolver implements PermissionsTeamResolver
{
    public function getPermissionsTeamId(): ?int
    {
        $tenantId = app(TenantContext::class)->currentTenantId();

        if ($tenantId === null || $tenantId === '' || ! ctype_digit($tenantId)) {
            return null;
        }

        return (int) $tenantId;
    }

    public function setPermissionsTeamId(int|string|Model|null $id): void
    {
        if ($id instanceof Model) {
            $id = $id->getKey();
        }

        $current = $this->getPermissionsTeamId();

        if ($id === null && $current === null) {
            return;
        }

        if ($id !== null && $current !== null && (string) $id === (string) $current) {
            return;
        }

        throw new LogicException('The permission team follows the tenant context; use ManagesTenantContext::runAs() instead of setPermissionsTeamId().');
    }
}

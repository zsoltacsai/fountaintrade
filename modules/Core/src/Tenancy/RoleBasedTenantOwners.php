<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use Illuminate\Database\DatabaseManager;

final readonly class RoleBasedTenantOwners implements TenantOwners
{
    public function __construct(private DatabaseManager $database) {}

    public function of(int $tenantId): array
    {
        $ids = $this->database->table('core_model_has_roles')
            ->join('core_roles', 'core_roles.id', '=', 'core_model_has_roles.role_id')
            ->where('core_model_has_roles.tenant_id', $tenantId)
            ->where('core_model_has_roles.model_type', (new User)->getMorphClass())
            ->where('core_roles.name', SystemRole::Owner->value)
            ->where('core_roles.guard_name', TenantPermissions::GUARD)
            ->pluck('core_model_has_roles.model_id')
            ->all();

        return array_values(User::query()->whereIn('id', $ids)->orderBy('id')->get()->all());
    }
}

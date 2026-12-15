<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Models\Role;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;

final readonly class CustomRoleService
{
    public const int NAME_MAX_LENGTH = 64;

    public const string FEATURE = 'core.custom-roles';

    public const string MANAGE_PERMISSION = 'core.roles.manage';

    public function __construct(
        private PermissionCatalog $catalog,
        private ConnectionInterface $database,
        private Container $container,
        private AuditLog $audit,
        private Entitlements $entitlements,
    ) {}

    public function isEntitled(): bool
    {
        return $this->entitlements->canUseFeature(self::FEATURE);
    }

    public function find(int $roleId): Role
    {
        $role = Role::query()
            ->visibleInCurrentTenant()
            ->whereNotNull('tenant_id')
            ->whereKey($roleId)
            ->first();

        if (! $role instanceof Role) {
            throw RoleAssignmentException::unknownRole();
        }

        return $role;
    }

    /**
     * @param  list<string>  $permissions
     */
    public function create(User $actor, string $name, array $permissions): Role
    {
        $tenantId = $this->currentTenantId();
        $this->assertEntitled();
        $this->assertMayManageRoles($actor);
        $name = $this->validName($name);
        $permissions = $this->validPermissions($actor, $permissions);

        $this->assertNameIsFree($tenantId, $name);

        $role = $this->database->transaction(function () use ($tenantId, $name, $permissions): Role {
            $role = Role::query()->create([
                'tenant_id' => $tenantId,
                'name' => $name,
                'guard_name' => TenantPermissions::GUARD,
            ]);

            $role->syncPermissions($permissions);
            $this->permissions()->forget();

            return $role->load('permissions');
        });

        $this->audit->record(new AuditEntry(
            action: 'role.created',
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'role',
            subjectId: $role->id,
            context: ['name' => $role->name, 'permissions' => $permissions],
        ));

        return $role;
    }

    /**
     * @param  list<string>  $permissions
     */
    public function update(User $actor, Role $role, string $name, array $permissions): Role
    {
        $tenantId = $this->currentTenantId();
        $this->assertEntitled();
        $this->assertMayManageRoles($actor);
        $role = $this->find($role->id);
        $name = $this->validName($name);
        $permissions = $this->validPermissions($actor, $permissions);
        $this->assertCanManage($actor, $role);

        if ($name !== $role->name) {
            $this->assertNameIsFree($tenantId, $name);
        }

        $previousName = $role->name;

        $updated = $this->database->transaction(function () use ($role, $name, $permissions): Role {
            $role->forceFill(['name' => $name])->save();
            $role->syncPermissions($permissions);
            $this->permissions()->forget();

            return $role->load('permissions');
        });

        $this->audit->record(new AuditEntry(
            action: 'role.updated',
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'role',
            subjectId: $updated->id,
            context: [
                'previous_name' => $previousName,
                'name' => $updated->name,
                'permissions' => $permissions,
            ],
        ));

        return $updated;
    }

    public function delete(User $actor, Role $role): void
    {
        $tenantId = $this->currentTenantId();
        $this->assertEntitled();
        $this->assertMayManageRoles($actor);
        $role = $this->find($role->id);
        $this->assertCanManage($actor, $role);

        $assigned = $this->database->table('core_model_has_roles')->where('role_id', $role->id)->exists();

        if ($assigned) {
            throw ValidationException::withMessages(['role' => [__('core::roles.errors.role_in_use')]]);
        }

        $roleId = $role->id;
        $roleName = $role->name;

        $role->delete();
        $this->permissions()->forget();

        $this->audit->record(new AuditEntry(
            action: 'role.deleted',
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'role',
            subjectId: $roleId,
            context: ['name' => $roleName],
        ));
    }

    private function assertEntitled(): void
    {
        if (! $this->isEntitled()) {
            throw RoleAssignmentException::customRolesNotEntitled();
        }
    }

    private function assertMayManageRoles(User $actor): void
    {
        if (! $this->permissions()->allows($actor, self::MANAGE_PERMISSION)) {
            throw RoleAssignmentException::rolesManagementDenied();
        }
    }

    private function validName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw ValidationException::withMessages(['name' => [__('validation.max.string', ['attribute' => 'name', 'max' => self::NAME_MAX_LENGTH])]]);
        }

        if (SystemRole::isReservedName($name)) {
            throw ValidationException::withMessages(['name' => [__('core::roles.errors.reserved_name')]]);
        }

        return $name;
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function validPermissions(User $actor, array $permissions): array
    {
        $permissions = array_values(array_unique($permissions));
        sort($permissions);

        foreach ($permissions as $permission) {
            if (! $this->catalog->has($permission)) {
                throw ValidationException::withMessages(['permissions' => [__('core::roles.errors.unknown_permission')]]);
            }
        }

        if (array_diff($permissions, $this->permissions()->permissionsFor($actor)) !== []) {
            throw RoleAssignmentException::roleNotAssignable();
        }

        return $permissions;
    }

    private function assertCanManage(User $actor, Role $role): void
    {
        $current = $role->permissions()->pluck('name')->map(static fn (mixed $name): string => (string) $name)->all();

        if (array_diff($current, $this->permissions()->permissionsFor($actor)) !== []) {
            throw RoleAssignmentException::roleNotAssignable();
        }
    }

    private function assertNameIsFree(int $tenantId, string $name): void
    {
        $taken = Role::query()
            ->where('tenant_id', $tenantId)
            ->where('guard_name', TenantPermissions::GUARD)
            ->where('name', $name)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => [__('core::roles.errors.name_taken')]]);
        }
    }

    private function currentTenantId(): int
    {
        $tenantId = $this->tenantContext()->currentTenantId();

        if ($tenantId === null || ! ctype_digit($tenantId) || ! $this->tenantContext()->exists($tenantId)) {
            throw MissingTenantContext::forModel(Role::class);
        }

        return (int) $tenantId;
    }

    private function permissions(): TenantPermissions
    {
        return $this->container->make(TenantPermissions::class);
    }

    private function tenantContext(): TenantContext
    {
        return $this->container->make(TenantContext::class);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Events\RoleAssigned;
use FountainTrade\Core\Events\RoleRevoked;
use FountainTrade\Core\Models\Role;
use FountainTrade\Core\Models\TenantUser;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;

final readonly class TenantRoleManager
{
    public function __construct(
        private ConnectionInterface $database,
        private Container $container,
    ) {}

    public function role(string $name): Role
    {
        $role = Role::query()
            ->visibleInCurrentTenant()
            ->where('guard_name', TenantPermissions::GUARD)
            ->where('name', $name)
            ->first();

        if (! $role instanceof Role) {
            throw RoleAssignmentException::unknownRole();
        }

        return $role;
    }

    /**
     * @return Collection<int, Role>
     */
    public function visibleRoles(): Collection
    {
        return Role::query()
            ->visibleInCurrentTenant()
            ->where('guard_name', TenantPermissions::GUARD)
            ->with('permissions')
            ->orderByRaw('tenant_id is not null')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Role>
     */
    public function assignableRoles(User $actor): Collection
    {
        return $this->visibleRoles()
            ->filter(fn (Role $role): bool => $this->canAssign($actor, $role))
            ->values();
    }

    /**
     * @return list<array{id: int, name: string, email: string, status: string, joined_at: string|null, roles: list<string>}>
     */
    public function members(?int $userId = null): array
    {
        $tenantId = $this->currentTenantId();

        $memberships = TenantUser::query()
            ->where('tenant_id', $tenantId)
            ->when($userId !== null, static fn ($query) => $query->where('user_id', $userId))
            ->orderBy('id')
            ->get();

        $users = User::query()->whereIn('id', $memberships->pluck('user_id'))->get()->keyBy('id');

        $roleNames = [];

        foreach ($this->database->table('core_model_has_roles')
            ->join('core_roles', 'core_roles.id', '=', 'core_model_has_roles.role_id')
            ->where('core_model_has_roles.tenant_id', $tenantId)
            ->where('core_model_has_roles.model_type', (new User)->getMorphClass())
            ->whereIn('core_model_has_roles.model_id', $memberships->pluck('user_id'))
            ->orderBy('core_roles.name')
            ->get(['core_model_has_roles.model_id', 'core_roles.name']) as $row) {
            $roleNames[(int) $row->model_id][] = (string) $row->name;
        }

        $members = [];

        foreach ($memberships as $membership) {
            $user = $users->get($membership->user_id);

            if (! $user instanceof User) {
                continue;
            }

            $members[] = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $membership->status->value,
                'joined_at' => $membership->joined_at?->toIso8601String(),
                'roles' => $roleNames[$user->id] ?? [],
            ];
        }

        return $members;
    }

    /**
     * @return array{id: int, name: string, email: string, status: string, joined_at: string|null, roles: list<string>}
     */
    public function member(int $userId): array
    {
        $member = $this->members($userId)[0] ?? null;

        if ($member === null) {
            throw RoleAssignmentException::notAMember();
        }

        return $member;
    }

    public function canAssign(User $actor, Role $role): bool
    {
        if ($role->systemRole() === SystemRole::Owner) {
            return false;
        }

        return array_diff($role->permissionNames(), $this->permissions()->permissionsFor($actor)) === [];
    }

    public function canManage(User $actor, User $target): bool
    {
        if ($this->permissions()->hasRole($target, SystemRole::Owner)) {
            return $this->permissions()->hasRole($actor, SystemRole::Owner);
        }

        return array_diff($this->permissions()->permissionsFor($target), $this->permissions()->permissionsFor($actor)) === [];
    }

    public function assign(User $target, Role $role, ?User $actor = null): void
    {
        $tenantId = $this->currentTenantId();

        $this->dispatch($this->database->transaction(function () use ($tenantId, $target, $role, $actor): array {
            $this->assertActiveMember($tenantId, $target);

            return $this->replaceRoles($tenantId, $target, $role, $actor);
        }));
    }

    public function changeRole(User $actor, User $target, string $roleName): void
    {
        $tenantId = $this->currentTenantId();

        $this->assertActiveMember($tenantId, $target);
        $role = $this->role($roleName);

        if ($role->systemRole() === SystemRole::Owner) {
            throw RoleAssignmentException::ownerRequiresTransfer();
        }

        if (! $this->canManage($actor, $target)) {
            throw RoleAssignmentException::memberNotManageable();
        }

        if (! $this->canAssign($actor, $role)) {
            throw RoleAssignmentException::roleNotAssignable();
        }

        $this->dispatch($this->database->transaction(function () use ($tenantId, $actor, $target, $role): array {
            $owners = $this->lockOwnersAndMembership($tenantId, $actor, $target);
            $this->assertOwnerManagedByOwner($owners, $actor, $target);
            $this->assertNotLastOwner($owners, $target);
            $this->assertNotSelf($actor, $target);

            return $this->replaceRoles($tenantId, $target, $role, $actor);
        }));
    }

    public function removeMember(User $actor, User $target): void
    {
        $tenantId = $this->currentTenantId();

        $this->assertActiveMember($tenantId, $target);

        if (! $this->canManage($actor, $target)) {
            throw RoleAssignmentException::memberNotManageable();
        }

        $this->dispatch($this->database->transaction(function () use ($tenantId, $actor, $target): array {
            $owners = $this->lockOwnersAndMembership($tenantId, $actor, $target);
            $this->assertOwnerManagedByOwner($owners, $actor, $target);
            $this->assertNotLastOwner($owners, $target);
            $this->assertNotSelf($actor, $target);

            $previous = $this->assignedRoles($tenantId, $target);
            $this->detachRoles($tenantId, $target);

            TenantUser::query()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $target->id)
                ->delete();

            return $this->revokedEvents($tenantId, $target, $previous, $actor);
        }));
    }

    public function transferOwnership(User $actor, User $target, ?string $actorRoleName = null): void
    {
        $tenantId = $this->currentTenantId();

        if (! $this->permissions()->hasRole($actor, SystemRole::Owner)) {
            throw RoleAssignmentException::ownerOnly();
        }

        if ($actor->is($target)) {
            throw RoleAssignmentException::selfChange();
        }

        $this->assertActiveMember($tenantId, $target);

        if ($this->permissions()->hasRole($target, SystemRole::Owner)) {
            throw RoleAssignmentException::alreadyOwner();
        }

        $ownerRole = $this->role(SystemRole::Owner->value);
        $actorRole = $actorRoleName === null ? null : $this->role($actorRoleName);

        if ($actorRole?->systemRole() === SystemRole::Owner) {
            $actorRole = null;
        }

        $this->dispatch($this->database->transaction(function () use ($tenantId, $actor, $target, $ownerRole, $actorRole): array {
            $owners = $this->lockOwnersAndMembership($tenantId, $actor, $target);

            if (! in_array($actor->id, $owners, true)) {
                throw RoleAssignmentException::ownerOnly();
            }

            if (in_array($target->id, $owners, true)) {
                throw RoleAssignmentException::alreadyOwner();
            }

            $events = $this->replaceRoles($tenantId, $target, $ownerRole, $actor);

            if ($actorRole instanceof Role) {
                $events = [...$events, ...$this->replaceRoles($tenantId, $actor, $actorRole, $actor)];
            }

            return $events;
        }));
    }

    /**
     * @return list<RoleAssigned|RoleRevoked>
     */
    private function replaceRoles(int $tenantId, User $target, Role $role, ?User $actor): array
    {
        $previous = $this->assignedRoles($tenantId, $target);
        $removed = $previous->reject(static fn (Role $existing): bool => $existing->is($role))->values();
        $alreadyAssigned = $previous->contains(static fn (Role $existing): bool => $existing->is($role));

        if ($removed->isNotEmpty()) {
            $this->database->table('core_model_has_roles')
                ->where('tenant_id', $tenantId)
                ->where('model_type', $target->getMorphClass())
                ->where('model_id', $target->id)
                ->whereIn('role_id', $removed->modelKeys())
                ->delete();
        }

        if (! $alreadyAssigned) {
            $this->database->table('core_model_has_roles')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'role_id' => $role->id,
                'model_type' => $target->getMorphClass(),
                'model_id' => $target->id,
            ]);
        }

        $target->unsetRelation('roles');
        $this->permissions()->forget();

        $events = $this->revokedEvents($tenantId, $target, $removed, $actor);

        if (! $alreadyAssigned) {
            $events[] = new RoleAssigned(
                tenantId: $tenantId,
                userId: $target->id,
                role: $role->name,
                systemRole: $role->isSystem(),
                actorId: $actor?->id,
                occurredAt: CarbonImmutable::now(),
            );
        }

        return $events;
    }

    private function detachRoles(int $tenantId, User $target): void
    {
        $this->database->table('core_model_has_roles')
            ->where('tenant_id', $tenantId)
            ->where('model_type', $target->getMorphClass())
            ->where('model_id', $target->id)
            ->delete();

        $target->unsetRelation('roles');
        $this->permissions()->forget();
    }

    /**
     * @param  Collection<int, Role>  $roles
     * @return list<RoleAssigned|RoleRevoked>
     */
    private function revokedEvents(int $tenantId, User $target, Collection $roles, ?User $actor): array
    {
        $events = [];

        foreach ($roles as $role) {
            $events[] = new RoleRevoked(
                tenantId: $tenantId,
                userId: $target->id,
                role: $role->name,
                systemRole: $role->isSystem(),
                actorId: $actor?->id,
                occurredAt: CarbonImmutable::now(),
            );
        }

        return $events;
    }

    /**
     * @param  list<RoleAssigned|RoleRevoked>  $events
     */
    private function dispatch(array $events): void
    {
        $this->permissions()->forget();

        foreach ($events as $event) {
            $this->events()->dispatch($event);
        }
    }

    /**
     * @return Collection<int, Role>
     */
    private function assignedRoles(int $tenantId, User $target): Collection
    {
        return Role::query()
            ->whereIn('id', $this->database->table('core_model_has_roles')
                ->where('tenant_id', $tenantId)
                ->where('model_type', $target->getMorphClass())
                ->where('model_id', $target->id)
                ->select('role_id'))
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<int>
     */
    private function lockOwnersAndMembership(int $tenantId, User $actor, User $target): array
    {
        $ownerRoleId = Role::query()->system()->where('name', SystemRole::Owner->value)->value('id');

        $owners = $ownerRoleId === null ? [] : $this->database->table('core_model_has_roles')
            ->join('core_tenant_user', static function (JoinClause $join): void {
                $join->on('core_tenant_user.user_id', '=', 'core_model_has_roles.model_id')
                    ->on('core_tenant_user.tenant_id', '=', 'core_model_has_roles.tenant_id');
            })
            ->where('core_model_has_roles.tenant_id', $tenantId)
            ->where('core_model_has_roles.role_id', $ownerRoleId)
            ->where('core_model_has_roles.model_type', $target->getMorphClass())
            ->where('core_tenant_user.status', TenantMembershipStatus::Active->value)
            ->orderBy('core_model_has_roles.model_id')
            ->lockForUpdate()
            ->pluck('core_model_has_roles.model_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $memberIds = array_values(array_unique([$actor->id, $target->id]));
        sort($memberIds);

        $locked = TenantUser::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('user_id', $memberIds)
            ->orderBy('user_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('user_id');

        $targetMembership = $locked->get($target->id);

        if (! $targetMembership instanceof TenantUser || $targetMembership->status !== TenantMembershipStatus::Active) {
            throw RoleAssignmentException::notAMember();
        }

        return array_values($owners);
    }

    /**
     * @param  list<int>  $owners
     */
    private function assertOwnerManagedByOwner(array $owners, User $actor, User $target): void
    {
        if (in_array($target->id, $owners, true) && ! in_array($actor->id, $owners, true)) {
            throw RoleAssignmentException::memberNotManageable();
        }
    }

    /**
     * @param  list<int>  $owners
     */
    private function assertNotLastOwner(array $owners, User $target): void
    {
        if (in_array($target->id, $owners, true) && count($owners) <= 1) {
            throw RoleAssignmentException::lastOwner();
        }
    }

    private function assertNotSelf(User $actor, User $target): void
    {
        if ($actor->is($target)) {
            throw RoleAssignmentException::selfManagement();
        }
    }

    private function assertActiveMember(int $tenantId, User $target): void
    {
        if (! $this->isActiveMember($tenantId, $target)) {
            throw RoleAssignmentException::notAMember();
        }
    }

    public function isActiveMember(int $tenantId, User $user): bool
    {
        return TenantUser::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->where('status', TenantMembershipStatus::Active->value)
            ->exists();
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

    private function events(): Dispatcher
    {
        return $this->container->make(Dispatcher::class);
    }
}

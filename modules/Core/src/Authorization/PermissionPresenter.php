<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;

final readonly class PermissionPresenter
{
    public function __construct(
        private PermissionCatalog $catalog,
        private TenantPermissions $permissions,
    ) {}

    /**
     * @return list<array{module: string, permissions: list<array{name: string, description: string, held: bool}>}>
     */
    public function groupsFor(User $actor): array
    {
        $held = $this->permissions->permissionsFor($actor);
        $groups = [];

        foreach ($this->catalog->active() as $permission) {
            $groups[$permission->module][] = [
                'name' => $permission->name,
                'description' => $permission->description,
                'held' => in_array($permission->name, $held, true),
            ];
        }

        ksort($groups);

        $result = [];

        foreach ($groups as $module => $permissions) {
            $result[] = ['module' => $module, 'permissions' => $permissions];
        }

        return $result;
    }
}

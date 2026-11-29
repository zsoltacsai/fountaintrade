<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use App\Modules\ModuleManager;
use App\Modules\ModulePermission;
use FountainTrade\Core\Contracts\Authorization\SystemRole;

final class PermissionCatalog
{
    /** @var array<string, ModulePermission>|null */
    private ?array $definitions = null;

    /** @var array<string, ModulePermission>|null */
    private ?array $active = null;

    public function __construct(private readonly ModuleManager $modules) {}

    /**
     * @return array<string, ModulePermission>
     */
    public function all(): array
    {
        if ($this->definitions === null) {
            $definitions = [];

            foreach ($this->modules->all() as $module) {
                foreach ($module->permissions as $permission) {
                    self::assertValid($permission);
                    $definitions[$permission->name] = $permission;
                }
            }

            ksort($definitions);
            $this->definitions = $definitions;
        }

        return $this->definitions;
    }

    /**
     * @return array<string, ModulePermission>
     */
    public function active(): array
    {
        return $this->active ??= array_filter($this->all(), static fn (ModulePermission $permission): bool => ! $permission->isRetired());
    }

    /**
     * @return array<string, string>
     */
    public function retired(): array
    {
        $retired = [];

        foreach ($this->all() as $name => $permission) {
            if ($permission->unusedSince !== null) {
                $retired[$name] = $permission->unusedSince;
            }
        }

        return $retired;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->active());
    }

    public function has(string $permission): bool
    {
        return isset($this->active()[$permission]);
    }

    public function declares(string $permission): bool
    {
        return isset($this->all()[$permission]);
    }

    /**
     * @return list<string>
     */
    public function grantsFor(SystemRole $role): array
    {
        if ($role === SystemRole::Owner) {
            return $this->names();
        }

        return array_values(array_map(
            static fn (ModulePermission $permission): string => $permission->name,
            array_filter($this->active(), static fn (ModulePermission $permission): bool => in_array($role->value, $permission->roles, true)),
        ));
    }

    public function define(ModulePermission $permission): void
    {
        self::assertValid($permission);

        $definitions = $this->all();
        $definitions[$permission->name] = $permission;
        ksort($definitions);

        $this->definitions = $definitions;
        $this->active = null;
    }

    private static function assertValid(ModulePermission $permission): void
    {
        foreach ($permission->roles as $roleName) {
            $role = SystemRole::tryFrom($roleName);

            if ($role === null) {
                throw InvalidPermissionDeclaration::unknownRole($permission->name, $roleName);
            }

            if ($role === SystemRole::Owner) {
                throw InvalidPermissionDeclaration::ownerIsImplicit($permission->name);
            }

            if (! $role->allowsPermission($permission->name)) {
                throw InvalidPermissionDeclaration::readOnlyRole($permission->name, $roleName);
            }
        }
    }
}

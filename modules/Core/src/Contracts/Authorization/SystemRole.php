<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Authorization;

enum SystemRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Cashier = 'cashier';
    case Accountant = 'accountant';

    public const array READ_ONLY_ACTIONS = ['view', 'export'];

    public function isReadOnly(): bool
    {
        return $this === self::Accountant;
    }

    public function allowsPermission(string $permission): bool
    {
        if (! $this->isReadOnly()) {
            return true;
        }

        $action = substr($permission, (int) strrpos($permission, '.') + 1);

        return in_array($action, self::READ_ONLY_ACTIONS, true);
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }

    public static function isReservedName(string $name): bool
    {
        return in_array(mb_strtolower(trim($name)), self::names(), true);
    }
}

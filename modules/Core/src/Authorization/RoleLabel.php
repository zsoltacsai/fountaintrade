<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use FountainTrade\Core\Contracts\Authorization\SystemRole;

final class RoleLabel
{
    public static function for(string $role): string
    {
        $key = match (SystemRole::tryFrom($role)) {
            SystemRole::Owner => 'core::roles.names.owner',
            SystemRole::Manager => 'core::roles.names.manager',
            SystemRole::Cashier => 'core::roles.names.cashier',
            SystemRole::Accountant => 'core::roles.names.accountant',
            null => null,
        };

        if ($key === null) {
            return $role;
        }

        $label = __($key);

        return is_string($label) ? $label : $role;
    }
}

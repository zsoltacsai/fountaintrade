<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use LogicException;

final class InvalidPermissionDeclaration extends LogicException
{
    public static function unknownRole(string $permission, string $role): self
    {
        return new self(sprintf('Permission [%s] grants unknown system role [%s].', $permission, $role));
    }

    public static function ownerIsImplicit(string $permission): self
    {
        return new self(sprintf('Permission [%s] lists the owner role; the owner always holds every permission.', $permission));
    }

    public static function readOnlyRole(string $permission, string $role): self
    {
        return new self(sprintf('Permission [%s] cannot be granted to the read-only role [%s]; only view and export permissions can.', $permission, $role));
    }
}

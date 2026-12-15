<?php

declare(strict_types=1);

namespace FountainTrade\Core\Authorization;

use RuntimeException;

final class RoleAssignmentException extends RuntimeException
{
    public function __construct(
        private readonly int $statusCode,
        private readonly string $translationKey,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function notAMember(): self
    {
        return new self(404, 'core::roles.errors.not_a_member', 'The user is not an active member of the tenant.');
    }

    public static function unknownRole(): self
    {
        return new self(422, 'core::roles.errors.unknown_role', 'The role does not exist in the tenant.');
    }

    public static function roleNotAssignable(): self
    {
        return new self(403, 'core::roles.errors.role_not_assignable', 'The role grants more than the actor holds.');
    }

    public static function twoFactorSelfServiceOnly(): self
    {
        return new self(403, 'core::roles.errors.two_factor_self_service', 'The member belongs to other workspaces or administers the platform, so the two-factor authentication cannot be reset from one workspace.');
    }

    public static function memberNotManageable(): self
    {
        return new self(403, 'core::roles.errors.member_not_manageable', 'The member holds more than the actor.');
    }

    public static function ownerRequiresTransfer(): self
    {
        return new self(422, 'core::roles.errors.owner_requires_transfer', 'The owner role is only granted through the ownership transfer.');
    }

    public static function ownerOnly(): self
    {
        return new self(403, 'core::roles.errors.owner_only', 'Only an owner can do this.');
    }

    public static function lastOwner(): self
    {
        return new self(422, 'core::roles.errors.last_owner', 'The last owner cannot be removed or demoted.');
    }

    public static function selfChange(): self
    {
        return new self(422, 'core::roles.errors.self_change', 'The ownership cannot be transferred to the actor.');
    }

    public static function selfManagement(): self
    {
        return new self(422, 'core::roles.errors.self_management', 'An actor cannot change their own role or remove themselves.');
    }

    public static function alreadyOwner(): self
    {
        return new self(422, 'core::roles.errors.already_owner', 'The member is already an owner.');
    }

    public static function customRolesNotEntitled(): self
    {
        return new self(403, 'core::roles.errors.custom_roles_not_entitled', 'The plan of the tenant does not include custom roles.');
    }

    public static function rolesManagementDenied(): self
    {
        return new self(403, 'core::roles.errors.roles_manage_required', 'The actor may not manage roles.');
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function translationKey(): string
    {
        return $this->translationKey;
    }
}

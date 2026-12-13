<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use RuntimeException;

final class InvitationException extends RuntimeException
{
    public function __construct(
        private readonly int $statusCode,
        private readonly string $translationKey,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self(404, 'core::invitations.errors.not_found', 'Invitation not found.');
    }

    public static function expired(): self
    {
        return new self(410, 'core::invitations.errors.expired', 'Invitation has expired.');
    }

    public static function alreadyAccepted(): self
    {
        return new self(410, 'core::invitations.errors.already_accepted', 'Invitation has already been accepted.');
    }

    public static function emailMismatch(): self
    {
        return new self(403, 'core::invitations.errors.email_mismatch', 'Authenticated user email does not match invitation.');
    }

    public static function authenticationRequired(): self
    {
        return new self(401, 'core::invitations.errors.authentication_required', 'Authentication required for existing user.');
    }

    public static function roleUnavailable(): self
    {
        return new self(410, 'core::invitations.errors.role_unavailable', 'The invited role no longer exists.');
    }

    public static function inviterNoLongerAllowed(): self
    {
        return new self(410, 'core::invitations.errors.inviter_no_longer_allowed', 'The inviter can no longer grant the invited role.');
    }

    public static function userLimitReached(): self
    {
        return new self(409, 'core::invitations.errors.user_limit_reached', 'The plan user limit is reached.');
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

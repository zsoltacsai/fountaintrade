<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\PrivateApi;

use RuntimeException;

final class PrivateApiException extends RuntimeException
{
    /**
     * @param  list<string>  $problems
     */
    private function __construct(public readonly string $reason, public readonly array $problems = [])
    {
        parent::__construct($reason);
    }

    public static function userNotFound(): self
    {
        return new self('user_not_found');
    }

    /**
     * @param  list<string>  $problems
     */
    public static function notEligible(array $problems): self
    {
        return new self('not_eligible', $problems);
    }

    public static function grantExists(): self
    {
        return new self('grant_exists');
    }

    public static function grantNotFound(): self
    {
        return new self('grant_not_found');
    }

    public static function grantInactive(): self
    {
        return new self('grant_inactive');
    }

    public static function tokenNotFound(): self
    {
        return new self('token_not_found');
    }

    public static function tokenInactive(): self
    {
        return new self('token_inactive');
    }

    public static function tokenLimitReached(): self
    {
        return new self('token_limit_reached');
    }

    public static function invalidScopes(): self
    {
        return new self('invalid_scopes');
    }

    public static function invalidExpiry(): self
    {
        return new self('invalid_expiry');
    }

    public static function invalidAllowlist(): self
    {
        return new self('invalid_allowlist');
    }

    public static function invalidClientKey(): self
    {
        return new self('invalid_client_key');
    }

    public static function invalidName(): self
    {
        return new self('invalid_name');
    }
}

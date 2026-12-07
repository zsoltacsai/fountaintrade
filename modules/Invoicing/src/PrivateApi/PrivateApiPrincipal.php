<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;

final readonly class PrivateApiPrincipal
{
    /**
     * @param  list<string>  $scopes
     */
    public function __construct(
        public int $grantId,
        public int $tokenId,
        public string $keyId,
        public int $tenantId,
        public int $userId,
        public string $clientKey,
        public array $scopes,
        public int $dailyIssueLimit,
        public CarbonImmutable $tokenExpiresAt,
        public string $currency,
        public PrivateApiMode $mode = PrivateApiMode::Sandbox,
    ) {}

    public function can(PrivateApiScope $scope): bool
    {
        return in_array($scope->value, $this->scopes, true);
    }
}

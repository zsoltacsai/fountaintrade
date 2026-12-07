<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\PrivateApi;

use Carbon\CarbonImmutable;

final readonly class PrivateApiGrantData
{
    /**
     * @param  list<string>  $scopeCeiling
     * @param  list<PrivateApiTokenData>  $tokens
     */
    public function __construct(
        public int $id,
        public int $tenantId,
        public string $tenantName,
        public int $userId,
        public string $userName,
        public string $userEmail,
        public string $status,
        public array $scopeCeiling,
        public int $dailyIssueLimit,
        public CarbonImmutable $expiresAt,
        public string $reason,
        public ?CarbonImmutable $revokedAt,
        public ?string $revokeReason,
        public int $activeTokens,
        public ?CarbonImmutable $lastUsedAt,
        public array $tokens,
        public CarbonImmutable $createdAt,
        public PrivateApiMode $mode = PrivateApiMode::Sandbox,
    ) {}
}

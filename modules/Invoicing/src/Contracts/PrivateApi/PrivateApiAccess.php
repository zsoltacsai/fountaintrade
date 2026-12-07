<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\PrivateApi;

use Carbon\CarbonImmutable;

interface PrivateApiAccess
{
    /**
     * @return list<PrivateApiGrantData>
     */
    public function grants(int $limit = 200): array;

    public function grant(int $grantId): ?PrivateApiGrantData;

    /**
     * @return list<PrivateApiMembershipOption>
     */
    public function candidates(string $email): array;

    /**
     * @param  list<string>  $scopeCeiling
     */
    public function createGrant(
        int $administratorId,
        int $userId,
        int $tenantId,
        array $scopeCeiling,
        CarbonImmutable $expiresAt,
        string $reason,
        int $dailyIssueLimit,
        PrivateApiMode $mode = PrivateApiMode::Sandbox,
    ): PrivateApiGrantData;

    public function revokeGrant(int $grantId, ?int $administratorId, string $reason): void;

    public function revokeAllGrants(?int $administratorId, string $reason): int;

    /**
     * @param  list<string>  $scopes
     * @param  list<string>  $ipAllowlist
     */
    public function createToken(
        int $grantId,
        int $administratorId,
        string $name,
        string $clientKey,
        array $scopes,
        array $ipAllowlist,
        CarbonImmutable $expiresAt,
    ): PrivateApiIssuedToken;

    public function rotateToken(int $tokenId, int $administratorId): PrivateApiIssuedToken;

    public function revokeToken(int $tokenId, int $administratorId, string $reason): void;

    /**
     * @return list<PrivateApiCallData>
     */
    public function calls(?int $grantId = null, int $limit = 100): array;
}

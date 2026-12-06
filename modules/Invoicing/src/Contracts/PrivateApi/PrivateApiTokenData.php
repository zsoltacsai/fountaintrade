<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\PrivateApi;

use Carbon\CarbonImmutable;

final readonly class PrivateApiTokenData
{
    /**
     * @param  list<string>  $scopes
     * @param  list<string>  $ipAllowlist
     */
    public function __construct(
        public int $id,
        public int $grantId,
        public string $keyId,
        public string $name,
        public string $clientKey,
        public array $scopes,
        public array $ipAllowlist,
        public CarbonImmutable $expiresAt,
        public ?CarbonImmutable $lastUsedAt,
        public ?string $lastUsedIp,
        public ?CarbonImmutable $revokedAt,
        public string $status,
        public CarbonImmutable $createdAt,
    ) {}
}

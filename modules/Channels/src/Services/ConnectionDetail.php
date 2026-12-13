<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectionSummary;
use FountainTrade\Channels\Models\Connection;

final readonly class ConnectionDetail
{
    public function __construct(
        public int $id,
        public string $connector,
        public string $name,
        public ConnectionStatus $status,
        public ConnectionMode $mode,
        public string $baseUrl,
        public ?string $storeName,
        public ?string $storeCurrency,
        public ?bool $pricesIncludeTax,
        public ?string $platformVersion,
        public ?string $reportedUrl,
        public ?string $credentialsFingerprint,
        public ?CarbonImmutable $credentialsRecordedAt,
        public ?CarbonImmutable $lastVerifiedAt,
        public int $failureCount,
        public ?string $pausedReason,
        public ?CarbonImmutable $revokedAt,
    ) {}

    public static function of(Connection $connection): self
    {
        $settings = $connection->settings ?? [];
        $storeName = $settings['store_name'] ?? null;
        $platformVersion = $settings['platform_version'] ?? null;

        return new self(
            id: $connection->id,
            connector: $connection->connector,
            name: $connection->name,
            status: $connection->status,
            mode: $connection->mode,
            baseUrl: $connection->base_url,
            storeName: is_string($storeName) ? $storeName : null,
            storeCurrency: $connection->store_currency,
            pricesIncludeTax: $connection->prices_include_tax,
            platformVersion: is_string($platformVersion) ? $platformVersion : null,
            reportedUrl: $connection->reported_url,
            credentialsFingerprint: $connection->credentials_fingerprint,
            credentialsRecordedAt: $connection->credentials_recorded_at,
            lastVerifiedAt: $connection->last_verified_at,
            failureCount: $connection->failure_count ?? 0,
            pausedReason: $connection->paused_reason,
            revokedAt: $connection->revoked_at,
        );
    }

    public function hasCredentials(): bool
    {
        return $this->credentialsFingerprint !== null;
    }

    public function toSummary(): ConnectionSummary
    {
        return new ConnectionSummary(
            id: $this->id,
            connector: $this->connector,
            name: $this->name,
            status: $this->status,
            mode: $this->mode,
            baseUrl: $this->baseUrl,
            storeName: $this->storeName,
            storeCurrency: $this->storeCurrency,
            credentialsFingerprint: $this->credentialsFingerprint,
            lastVerifiedAt: $this->lastVerifiedAt,
            pausedReason: $this->pausedReason,
        );
    }
}

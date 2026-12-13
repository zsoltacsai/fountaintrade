<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectionSummary;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $connector
 * @property string $name
 * @property ConnectionStatus $status
 * @property ConnectionMode $mode
 * @property string $base_url
 * @property string|null $reported_url
 * @property string|null $store_currency
 * @property bool|null $prices_include_tax
 * @property array<string, string>|null $credentials
 * @property string|null $credentials_fingerprint
 * @property CarbonImmutable|null $credentials_recorded_at
 * @property array<string, mixed>|null $settings
 * @property CarbonImmutable|null $last_verified_at
 * @property CarbonImmutable|null $last_success_at
 * @property int $failure_count
 * @property string|null $paused_reason
 * @property int|null $created_by
 * @property int|null $revoked_by
 * @property CarbonImmutable|null $revoked_at
 */
final class Connection extends Model
{
    use BelongsToTenant;

    protected $table = 'channels_connections';

    protected $guarded = [];

    /**
     * @var list<string>
     */
    protected $hidden = ['credentials', 'webhook_secrets', 'webhook_key_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ConnectionStatus::class,
            'mode' => ConnectionMode::class,
            'prices_include_tax' => 'boolean',
            'credentials' => 'encrypted:array',
            'webhook_secrets' => 'encrypted:array',
            'settings' => 'array',
            'credentials_recorded_at' => 'immutable_datetime',
            'last_verified_at' => 'immutable_datetime',
            'last_success_at' => 'immutable_datetime',
            'throttled_until' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'failure_count' => 'integer',
        ];
    }

    public function toSummary(): ConnectionSummary
    {
        $storeName = $this->settings['store_name'] ?? null;

        return new ConnectionSummary(
            id: $this->id,
            connector: $this->connector,
            name: $this->name,
            status: $this->status,
            mode: $this->mode,
            baseUrl: $this->base_url,
            storeName: is_string($storeName) ? $storeName : null,
            storeCurrency: $this->store_currency,
            credentialsFingerprint: $this->credentials_fingerprint,
            lastVerifiedAt: $this->last_verified_at,
            pausedReason: $this->paused_reason,
        );
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\OutboundTarget;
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
 * @property string|null $webhook_key_hash
 * @property string|null $webhook_previous_key_hash
 * @property array{current?: string|null, previous?: string|null, previous_until?: int|null}|null $webhook_secrets
 * @property CarbonImmutable|null $credentials_recorded_at
 * @property array<string, mixed>|null $settings
 * @property string $publish_scope
 * @property list<int>|null $publish_category_ids
 * @property bool $publish_auto
 * @property CarbonImmutable|null $last_verified_at
 * @property CarbonImmutable|null $last_success_at
 * @property int $failure_count
 * @property int $outbound_failures
 * @property CarbonImmutable|null $throttled_until
 * @property CarbonImmutable|null $degraded_since
 * @property int|null $fulfilment_location_id
 * @property CarbonImmutable|null $probe_at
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
            'publish_category_ids' => 'array',
            'publish_auto' => 'boolean',
            'credentials_recorded_at' => 'immutable_datetime',
            'last_verified_at' => 'immutable_datetime',
            'last_success_at' => 'immutable_datetime',
            'throttled_until' => 'immutable_datetime',
            'degraded_since' => 'immutable_datetime',
            'probe_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'failure_count' => 'integer',
        ];
    }

    public function access(OutboundTarget $target): ConnectionAccess
    {
        return new ConnectionAccess($target, $this->getAttributeValue('credentials') ?? []);
    }
}

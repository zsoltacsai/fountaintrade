<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $connection_id
 * @property string $source
 * @property string $delivery_id
 * @property string $body_hash
 * @property string $topic
 * @property string $resource_type
 * @property string $external_id
 * @property string $status
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $reread_at
 * @property CarbonImmutable|null $processed_at
 */
final class InboundEvent extends Model
{
    use BelongsToTenant;

    public const string RECEIVED = 'received';

    public const string IGNORED = 'ignored';

    public const string PROCESSED = 'processed';

    public const string FAILED = 'failed';

    protected $table = 'channels_inbound_events';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'immutable_datetime',
            'reread_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}

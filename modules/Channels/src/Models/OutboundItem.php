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
 * @property int $link_id
 * @property string $kind
 * @property string $status
 * @property CarbonImmutable|null $dirty_at
 * @property CarbonImmutable|null $not_before
 * @property int $attempts
 * @property string|null $last_error_code
 * @property CarbonImmutable|null $last_attempt_at
 * @property string|null $claimed_by
 * @property string|null $computed_quantity
 * @property CarbonImmutable|null $computed_at
 */
final class OutboundItem extends Model
{
    use BelongsToTenant;

    public const string KIND_STOCK = 'stock';

    public const string KIND_PRICE = 'price';

    public const string DIRTY = 'dirty';

    public const string SENDING = 'sending';

    public const string FAILED = 'failed';

    public const string SHADOW = 'shadow';

    protected $table = 'channels_outbound_items';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dirty_at' => 'immutable_datetime',
            'not_before' => 'immutable_datetime',
            'last_attempt_at' => 'immutable_datetime',
            'claimed_until' => 'immutable_datetime',
            'computed_at' => 'immutable_datetime',
            'attempts' => 'integer',
        ];
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $connection_id
 * @property int $product_id
 * @property string|null $external_id
 * @property string|null $external_parent_id
 * @property string|null $external_sku
 * @property LinkStatus $status
 * @property string $matched_by
 * @property string|null $stock_synced_hash
 * @property string|null $price_synced_hash
 * @property string|null $product_synced_hash
 * @property string|null $warning
 * @property string|null $publish_key
 * @property int $publish_attempts
 * @property CarbonImmutable|null $publish_claimed_until
 * @property CarbonImmutable|null $product_dirty_at
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 */
final class ProductLink extends Model
{
    use BelongsToTenant;

    protected $table = 'channels_product_links';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => LinkStatus::class,
            'created_at' => 'immutable_datetime',
            'publish_claimed_until' => 'immutable_datetime',
            'product_dirty_at' => 'immutable_datetime',
            'publish_attempts' => 'integer',
            'stock_synced_at' => 'immutable_datetime',
            'price_synced_at' => 'immutable_datetime',
        ];
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string $format
 * @property string $locale
 * @property string $currency_code
 * @property string $link_template
 * @property string $image_template
 * @property string|null $default_brand
 * @property string|null $additional_image_template
 * @property int $additional_image_count
 * @property bool $only_in_stock
 * @property bool $enabled
 * @property string $scope
 * @property list<int>|null $category_ids
 * @property string $token_hash
 * @property CarbonImmutable|null $token_rotated_at
 * @property int|null $shipping_delay_days
 * @property CarbonImmutable|null $full_fetched_at
 * @property int|null $full_max_product_id
 */
final class FeedProfile extends Model
{
    use BelongsToTenant;

    public const string SCOPE_ALL = 'all';

    public const string SCOPE_SELECTED = 'selected';

    protected $table = 'channels_feed_profiles';

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'only_in_stock' => 'boolean',
            'enabled' => 'boolean',
            'category_ids' => 'array',
            'token_rotated_at' => 'immutable_datetime',
            'full_fetched_at' => 'immutable_datetime',
            'shipping_delay_days' => 'integer',
            'full_max_product_id' => 'integer',
        ];
    }
}

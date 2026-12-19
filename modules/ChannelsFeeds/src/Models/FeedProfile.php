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
 * @property bool $only_in_stock
 * @property bool $enabled
 * @property string $token_hash
 * @property CarbonImmutable|null $token_rotated_at
 */
final class FeedProfile extends Model
{
    use BelongsToTenant;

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
            'token_rotated_at' => 'immutable_datetime',
        ];
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $profile_id
 * @property int $product_id
 * @property string $mode
 */
final class FeedSelection extends Model
{
    use BelongsToTenant;

    public const string INCLUDE = 'include';

    public const string EXCLUDE = 'exclude';

    protected $table = 'channels_feed_selections';

    protected $guarded = [];
}

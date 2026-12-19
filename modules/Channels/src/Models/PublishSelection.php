<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $connection_id
 * @property int $product_id
 * @property string $mode
 */
final class PublishSelection extends Model
{
    use BelongsToTenant;

    public const string INCLUDE = 'include';

    public const string EXCLUDE = 'exclude';

    protected $table = 'channels_publish_selections';

    protected $guarded = [];
}

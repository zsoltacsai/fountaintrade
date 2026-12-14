<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $run_id
 * @property string $external_id
 * @property string|null $external_parent_id
 * @property string|null $external_sku
 * @property string $name
 * @property string $bucket
 * @property string|null $reason
 * @property int|null $matched_product_id
 * @property string|null $matched_by
 * @property string $decision
 */
final class LinkCandidate extends Model
{
    use BelongsToTenant;

    public const string MATCHED = 'matched';

    public const string SHOP_ONLY = 'shop_only';

    public const string AMBIGUOUS = 'ambiguous';

    public const string PENDING = 'pending';

    public const string LINKED = 'linked';

    public const string DISMISSED = 'dismissed';

    public $timestamps = false;

    protected $table = 'channels_link_candidates';

    protected $guarded = [];
}

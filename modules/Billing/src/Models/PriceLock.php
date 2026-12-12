<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $subscription_id
 * @property string|null $plan_slug
 * @property int $price_version
 * @property string $currency
 * @property Carbon $locked_until
 * @property string $source
 * @property string|null $reason
 * @property int|null $granted_by
 * @property Carbon|null $released_at
 * @property string|null $released_reason
 */
#[Fillable(['subscription_id', 'plan_slug', 'price_version', 'currency', 'locked_until', 'source', 'reason', 'granted_by', 'released_at', 'released_reason'])]
final class PriceLock extends Model
{
    use BelongsToTenant;

    public const string EARLY_CUSTOMER = 'early_customer';

    public const string ADMIN = 'admin';

    protected $table = 'billing_price_locks';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['locked_until' => 'datetime', 'released_at' => 'datetime', 'price_version' => 'integer'];
    }
}

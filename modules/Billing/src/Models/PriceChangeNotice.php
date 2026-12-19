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
 * @property int $price_version
 * @property string $plan_slug
 * @property string $cycle
 * @property string $currency
 * @property list<string>|null $addons
 * @property int $old_amount_minor
 * @property int $new_amount_minor
 * @property Carbon $effective_at
 * @property string $status
 * @property string|null $reason
 * @property int|null $scheduled_by
 * @property string|null $skip_reason
 * @property int $attempts
 * @property Carbon|null $notified_at
 * @property Carbon|null $applied_at
 */
#[Fillable([
    'subscription_id',
    'price_version',
    'plan_slug',
    'cycle',
    'currency',
    'addons',
    'old_amount_minor',
    'new_amount_minor',
    'effective_at',
    'status',
    'reason',
    'scheduled_by',
    'skip_reason',
    'attempts',
    'notified_at',
    'applied_at',
])]
final class PriceChangeNotice extends Model
{
    use BelongsToTenant;

    public const string PENDING = 'pending';

    public const string NOTIFIED = 'notified';

    public const string APPLIED = 'applied';

    public const string SKIPPED = 'skipped';

    public const string FAILED = 'failed';

    protected $table = 'billing_price_change_notices';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'addons' => 'array',
            'price_version' => 'integer',
            'old_amount_minor' => 'integer',
            'new_amount_minor' => 'integer',
            'attempts' => 'integer',
            'effective_at' => 'datetime',
            'notified_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }
}

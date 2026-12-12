<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $link_id
 * @property int $referrer_tenant_id
 * @property int $referee_tenant_id
 * @property string $status
 * @property string|null $reject_reason
 * @property int|null $attributed_by
 * @property Carbon|null $qualified_at
 * @property Carbon|null $first_paid_at
 * @property Carbon|null $created_at
 * @property string $referrer_reward
 * @property string $referee_reward
 */
#[Fillable(['link_id', 'referrer_tenant_id', 'referee_tenant_id', 'status', 'reject_reason', 'attributed_by', 'qualified_at', 'first_paid_at', 'referrer_reward', 'referee_reward'])]
final class Referral extends Model
{
    public const string ATTRIBUTED = 'attributed';

    public const string QUALIFIED = 'qualified';

    public const string REVIEW = 'review';

    public const string REJECTED = 'rejected';

    public const string REWARD_NONE = 'none';

    public const string REWARD_PENDING = 'pending';

    public const string REWARD_CREDITED = 'credited';

    public const string REWARD_CAPPED = 'capped';

    protected $table = 'billing_referrals';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['qualified_at' => 'datetime', 'first_paid_at' => 'datetime'];
    }
}

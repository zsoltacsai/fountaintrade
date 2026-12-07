<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $coupon_id
 * @property int $code_id
 * @property int $tenant_id
 * @property Carbon $redeemed_at
 */
#[Fillable(['coupon_id', 'code_id', 'redeemed_at'])]
final class CouponRedemption extends Model
{
    use BelongsToTenant;

    protected $table = 'billing_coupon_redemptions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['redeemed_at' => 'datetime'];
    }
}

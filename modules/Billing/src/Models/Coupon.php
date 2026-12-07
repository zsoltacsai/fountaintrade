<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $type
 * @property string|null $plan_grant_slug
 * @property int|null $plan_grant_months
 * @property list<string>|null $countries
 * @property Carbon|null $expires_at
 * @property string|null $issued_to
 * @property bool $is_active
 * @property int|null $created_by
 */
#[Fillable([
    'name',
    'type',
    'plan_grant_slug',
    'plan_grant_months',
    'countries',
    'expires_at',
    'issued_to',
    'is_active',
    'created_by',
])]
final class Coupon extends Model
{
    public const string TYPE_PLAN_GRANT = 'plan_grant';

    protected $table = 'billing_coupons';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'countries' => 'array',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
            'plan_grant_months' => 'integer',
        ];
    }

    /**
     * @return HasMany<CouponCode, $this>
     */
    public function codes(): HasMany
    {
        return $this->hasMany(CouponCode::class, 'coupon_id');
    }
}

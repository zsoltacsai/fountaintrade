<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $coupon_id
 * @property string $code_hash
 * @property string $code_hint
 * @property Carbon|null $redeemed_at
 * @property Carbon|null $revoked_at
 */
#[Fillable(['coupon_id', 'code_hash', 'code_hint', 'redeemed_at', 'revoked_at'])]
final class CouponCode extends Model
{
    protected $table = 'billing_coupon_codes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'redeemed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Coupon, $this>
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }
}

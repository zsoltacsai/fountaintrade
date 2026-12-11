<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $code
 * @property bool $is_active
 */
#[Fillable(['tenant_id', 'code', 'is_active'])]
final class ReferralLink extends Model
{
    protected $table = 'billing_referral_links';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}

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
 * @property string $provider
 * @property string $provider_subscription_ref
 * @property bool $livemode
 * @property string $provider_status
 * @property Carbon|null $current_period_end
 * @property string|null $drift
 * @property Carbon|null $last_reconciled_at
 */
#[Fillable([
    'subscription_id',
    'provider',
    'provider_subscription_ref',
    'livemode',
    'provider_status',
    'current_period_end',
    'drift',
    'last_reconciled_at',
])]
final class ProviderSubscription extends Model
{
    use BelongsToTenant;

    protected $table = 'billing_provider_subscriptions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'livemode' => 'boolean',
            'current_period_end' => 'datetime',
            'last_reconciled_at' => 'datetime',
        ];
    }
}

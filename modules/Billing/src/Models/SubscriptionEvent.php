<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $subscription_id
 * @property int $tenant_id
 * @property string $event
 * @property SubscriptionStatus|null $from_status
 * @property SubscriptionStatus $to_status
 * @property BillingMode $billing_mode
 * @property string $plan_slug
 * @property string $source
 * @property string|null $note
 * @property Carbon $occurred_at
 * @property Carbon|null $created_at
 */
#[Fillable([
    'subscription_id',
    'event',
    'from_status',
    'to_status',
    'billing_mode',
    'plan_slug',
    'source',
    'note',
    'occurred_at',
])]
final class SubscriptionEvent extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'billing_subscription_events';

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('Subscription events are append-only.');
        });

        self::deleting(static function (): never {
            throw new LogicException('Subscription events are append-only.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => SubscriptionStatus::class,
            'to_status' => SubscriptionStatus::class,
            'billing_mode' => BillingMode::class,
            'occurred_at' => 'datetime',
        ];
    }
}

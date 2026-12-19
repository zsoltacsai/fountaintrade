<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $public_id
 * @property SubscriptionStatus $status
 * @property BillingMode $billing_mode
 * @property string $plan_slug
 * @property list<string>|null $addons
 * @property Carbon|null $comped_until
 * @property Carbon|null $canceled_at
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $grace_ends_at
 * @property Carbon|null $read_only_since
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'public_id',
    'status',
    'billing_mode',
    'plan_slug',
    'addons',
    'comped_until',
    'canceled_at',
    'trial_ends_at',
    'grace_ends_at',
    'read_only_since',
])]
final class Subscription extends Model
{
    use BelongsToTenant;

    protected $table = 'billing_subscriptions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'billing_mode' => BillingMode::class,
            'addons' => 'array',
            'comped_until' => 'datetime',
            'canceled_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'read_only_since' => 'datetime',
        ];
    }

    public function toData(): SubscriptionData
    {
        return new SubscriptionData(
            publicId: $this->public_id,
            tenantId: $this->tenant_id,
            status: $this->status,
            billingMode: $this->billing_mode,
            planSlug: $this->plan_slug,
            compedUntil: $this->comped_until === null ? null : CarbonImmutable::instance($this->comped_until),
            canceledAt: $this->canceled_at === null ? null : CarbonImmutable::instance($this->canceled_at),
            trialEndsAt: $this->trial_ends_at === null ? null : CarbonImmutable::instance($this->trial_ends_at),
            graceEndsAt: $this->grace_ends_at === null ? null : CarbonImmutable::instance($this->grace_ends_at),
            readOnlySince: $this->read_only_since === null ? null : CarbonImmutable::instance($this->read_only_since),
            addons: array_values(array_filter($this->addons ?? [], is_string(...))),
        );
    }
}

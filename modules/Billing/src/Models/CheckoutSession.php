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
 * @property string $public_id
 * @property string $plan_slug
 * @property string $cycle
 * @property string $currency
 * @property list<string>|null $addons
 * @property int $amount_minor
 * @property int $price_version
 * @property string $status
 * @property string $provider
 * @property string|null $provider_session_ref
 * @property bool $livemode
 * @property int|null $pending_tenant_id
 * @property int $created_by
 * @property Carbon $expires_at
 * @property Carbon|null $completed_at
 */
#[Fillable([
    'public_id',
    'plan_slug',
    'cycle',
    'currency',
    'addons',
    'amount_minor',
    'price_version',
    'status',
    'provider',
    'provider_session_ref',
    'livemode',
    'created_by',
    'expires_at',
    'completed_at',
])]
final class CheckoutSession extends Model
{
    use BelongsToTenant;

    public const string PENDING = 'pending';

    public const string COMPLETED = 'completed';

    public const string EXPIRED = 'expired';

    protected $table = 'billing_checkout_sessions';

    public function close(string $status): void
    {
        $this->forceFill([
            'status' => $status,
            'pending_tenant_id' => null,
            'completed_at' => $status === self::COMPLETED ? now() : $this->completed_at,
        ])->save();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'addons' => 'array',
            'amount_minor' => 'integer',
            'price_version' => 'integer',
            'livemode' => 'boolean',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}

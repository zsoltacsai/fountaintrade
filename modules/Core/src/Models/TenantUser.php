<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property TenantMembershipStatus $status
 * @property Carbon|null $joined_at
 * @property Carbon|null $last_selected_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class TenantUser extends Pivot
{
    public $incrementing = true;

    protected $table = 'core_tenant_user';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => TenantMembershipStatus::Active->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TenantMembershipStatus::class,
            'joined_at' => 'datetime',
            'last_selected_at' => 'datetime',
        ];
    }
}

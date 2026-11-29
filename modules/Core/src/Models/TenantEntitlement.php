<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $plan_id
 * @property list<string> $addons
 * @property array<string, int|null>|null $limit_overrides
 * @property array<string, bool>|null $feature_overrides
 * @property string|null $changed_by
 * @property string|null $changed_from
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Plan $plan
 * @property-read Tenant $tenant
 */
#[Fillable(['plan_id', 'addons', 'limit_overrides', 'feature_overrides', 'changed_by', 'changed_from'])]
final class TenantEntitlement extends Model
{
    use BelongsToTenant;

    protected $table = 'core_tenant_entitlements';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'addons' => 'array',
            'limit_overrides' => 'array',
            'feature_overrides' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}

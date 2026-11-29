<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property int $id
 * @property int|null $tenant_id
 * @property string $name
 * @property string $guard_name
 * @property-read Collection<int, Permission> $permissions
 */
final class Role extends SpatieRole
{
    protected $hidden = ['tenant_scope', 'pivot'];

    public function isSystem(): bool
    {
        return $this->tenant_id === null;
    }

    public function systemRole(): ?SystemRole
    {
        return $this->isSystem() ? SystemRole::tryFrom($this->name) : null;
    }

    /**
     * @return list<string>
     */
    public function permissionNames(): array
    {
        /** @var list<string> $names */
        $names = $this->permissions->pluck('name')->sort()->values()->all();

        return $names;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleInCurrentTenant(Builder $query): Builder
    {
        $tenantId = app(TenantContext::class)->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel(self::class);
        }

        return $query->where(fn (Builder $scoped): Builder => $scoped
            ->whereNull($this->qualifyColumn('tenant_id'))
            ->orWhere($this->qualifyColumn('tenant_id'), (int) $tenantId));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSystem(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('tenant_id'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
        ];
    }
}

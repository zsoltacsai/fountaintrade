<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Authorization\TenantRoleManager;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tenancy\TenantSelector;

trait InteractsWithTenantRoles
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function memberWithRole(Tenant $tenant, SystemRole|string $role, array $attributes = []): User
    {
        $factory = User::factory();

        if ($role === SystemRole::Owner) {
            $factory = $factory->withTwoFactor();
        }

        $user = $factory->create($attributes);
        $this->joinTenant($tenant, $user, $role);

        return $user;
    }

    protected function joinTenant(Tenant $tenant, User $user, SystemRole|string|null $role): void
    {
        $tenant->users()->attach($user->id, [
            'status' => TenantMembershipStatus::Active->value,
            'joined_at' => now(),
        ]);

        if ($role === null) {
            return;
        }

        $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, function () use ($user, $role): void {
            $roles = $this->app->make(TenantRoleManager::class);
            $roles->assign($user, $roles->role($role instanceof SystemRole ? $role->value : $role));
        });
    }

    protected function grantPlan(Tenant $tenant, string $plan = 'premium'): void
    {
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenant->id, $plan, actor: 'test');
    }

    protected function grantCustomRoles(Tenant $tenant, string $plan = 'premium'): void
    {
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenant->id, $plan, actor: 'test');
    }

    protected function actAsTenant(Tenant $tenant): string
    {
        $key = 'selection-'.$tenant->id.'-'.bin2hex(random_bytes(8));

        $this->app->make(ManagesTenantContext::class)->set($tenant->id);
        $this->withSession([TenantSelector::SESSION_KEY => ['tenant_id' => $tenant->id, 'key' => $key]]);

        return $key;
    }
}

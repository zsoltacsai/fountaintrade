<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\InvoicingHu\Keys\NavKeyManager;
use FountainTrade\InvoicingHu\Keys\NavProductionApprovals;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithTenants;

trait PreparesNavKeys
{
    use InteractsWithTenants;

    /**
     * @var array{password: string, signing_key: string, exchange_key: string, tax_number: string}
     */
    protected array $navAccount = [
        'password' => 'Nav-Password-1',
        'signing_key' => 'ce-8f5e-215119fa7dd621DLMRHRLH2S',
        'exchange_key' => '0123456789abcdef',
        'tax_number' => '12345678',
    ];

    protected function fakeNav(): FakeNavOnlineInvoice
    {
        return FakeNavOnlineInvoice::register(['techuser' => $this->navAccount]);
    }

    /**
     * @return array{0: int, 1: User}
     */
    protected function navTenant(bool $flag = true, bool $entitled = true, string $country = 'HU', SystemRole $role = SystemRole::Owner, bool $twoFactor = true): array
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->actAsTenant($tenantId);
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update(['tax_number' => '12345678-2-06', 'headquarters_country' => $country]);

        if ($flag) {
            $this->enableFeature(NavKeyManager::FLAG, FeatureScope::tenant($tenantId));
        }

        if ($entitled) {
            Artisan::call('ft:plans:seed');
            $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'business');
        }

        if (! $twoFactor) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        }

        return [$tenantId, $user];
    }

    /**
     * @param  array<string, string>  $override
     * @return array<string, string>
     */
    protected function navValues(array $override = []): array
    {
        return ['login' => 'techuser', ...$this->navAccount, ...$override];
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function grantRole(int $tenantId, User $user, array $permissions): void
    {
        $roleId = (int) DB::table('core_roles')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Custom '.bin2hex(random_bytes(4)),
            'guard_name' => TenantPermissions::GUARD,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissions as $permission) {
            DB::table('core_role_has_permissions')->insert([
                'permission_id' => (int) DB::table('core_permissions')->where('name', $permission)->value('id'),
                'role_id' => $roleId,
            ]);
        }

        DB::table('core_model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
            'tenant_id' => $tenantId,
        ]);

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->app->make(TenantPermissions::class)->forget();
    }

    protected function giveTwoFactor(User $user): void
    {
        $template = User::factory()->withTwoFactor()->make();
        $user->forceFill([
            'two_factor_secret' => $template->getAttributes()['two_factor_secret'],
            'two_factor_recovery_codes' => $template->getAttributes()['two_factor_recovery_codes'],
            'two_factor_confirmed_at' => $template->getAttributes()['two_factor_confirmed_at'],
        ])->save();
    }

    protected function approveProduction(int $tenantId, ?int $userId = null): void
    {
        DB::table('invoicinghu_nav_production_approvals')->updateOrInsert(
            ['tenant_id' => $tenantId],
            ['approved_by' => $userId, 'approved_at' => now(), 'confirmed_with' => 'tax_number', 'revoked_by' => null, 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    protected function manager(): NavKeyManager
    {
        $this->app->forgetInstance(NavKeyManager::class);
        $this->app->forgetInstance(NavProductionApprovals::class);

        return $this->app->make(NavKeyManager::class);
    }

    protected function switchTenant(int $tenantId): void
    {
        $this->actAsTenant($tenantId);
        $this->app->forgetInstance(NavKeyManager::class);
    }
}

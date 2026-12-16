<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\InvoicingHu\Keys\NavKeyManager;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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

    protected function manager(): NavKeyManager
    {
        $this->app->forgetInstance(NavKeyManager::class);

        return $this->app->make(NavKeyManager::class);
    }

    protected function switchTenant(int $tenantId): void
    {
        $this->actAsTenant($tenantId);
        $this->app->forgetInstance(NavKeyManager::class);
    }
}

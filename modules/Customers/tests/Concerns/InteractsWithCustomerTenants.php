<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Models\Customer;
use Illuminate\Support\Facades\DB;

trait InteractsWithCustomerTenants
{
    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner): array
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Customer Store',
            'slug' => 'customer-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->app->make(Entitlements::class)->enableModuleForTenant($tenantId, 'customers');

        $user = $role === SystemRole::Owner
            ? User::factory()->withTwoFactor()->create()
            : User::factory()->create();

        DB::table('core_tenant_user')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = DB::table('core_roles')
            ->whereNull('tenant_id')
            ->where('guard_name', TenantPermissions::GUARD)
            ->where('name', $role->value)
            ->value('id');

        DB::table('core_model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => (new User)->getMorphClass(),
            'model_id' => $user->id,
            'tenant_id' => $tenantId,
        ]);

        return [$tenantId, $user];
    }

    protected function actAsTenant(int $tenantId): string
    {
        $key = 'customer-selection-'.$tenantId.'-'.bin2hex(random_bytes(8));

        $this->seedCountries();

        $this->app->make(ManagesTenantContext::class)->set((string) $tenantId);
        $this->withSession(['core.tenant' => ['tenant_id' => $tenantId, 'key' => $key]]);

        return $key;
    }

    protected function seedCountries(): void
    {
        foreach ([
            ['HU', 'Magyarország', 'Hungary', 'HUF', 'hu', 'Europe/Budapest'],
            ['DE', 'Németország', 'Germany', 'EUR', 'de', 'Europe/Berlin'],
        ] as [$code, $nameHu, $nameEn, $currency, $locale, $timezone]) {
            DB::table('core_countries')->insertOrIgnore([
                'code' => $code,
                'name_hu' => $nameHu,
                'name_en' => $nameEn,
                'default_currency' => $currency,
                'default_locale' => $locale,
                'default_timezone' => $timezone,
                'capability_level' => 'full',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createCustomer(int $tenantId, array $attributes = []): Customer
    {
        return Customer::forTenant($tenantId, static fn (): Customer => Customer::query()->create(array_merge([
            'name' => 'Test customer',
            'type' => CustomerType::PrivatePerson,
            'email' => null,
            'phone' => null,
            'tax_number' => null,
            'country_code' => 'HU',
            'postal_code' => '1051',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
            'notes' => null,
            'active' => true,
        ], $attributes)));
    }
}

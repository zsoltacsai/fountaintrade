<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Support;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\AddonSlug;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\DB;

trait InteractsWithAiTenants
{
    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(?SystemRole $role = SystemRole::Owner, bool $withAi = true): array
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Ai Store',
            'slug' => 'ai-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, PlanSlug::Business, $withAi ? [AddonSlug::Ai] : []);

        return [$tenantId, $this->addMember($tenantId, $role)];
    }

    protected function addMember(int $tenantId, ?SystemRole $role): User
    {
        $user = User::factory()->create();

        DB::table('core_tenant_user')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($role !== null) {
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
        }

        return $user;
    }

    protected function actAsTenant(int $tenantId): void
    {
        foreach ([['HU', 'Magyarország', 'Hungary', 'HUF', 'hu', 'Europe/Budapest']] as [$code, $nameHu, $nameEn, $currency, $locale, $timezone]) {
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

        $this->app->make(ManagesTenantContext::class)->set((string) $tenantId);
        $this->withSession(['core.tenant' => ['tenant_id' => $tenantId, 'key' => 'ai-selection-'.$tenantId.'-'.bin2hex(random_bytes(8))]]);
    }

    protected function locationOf(int $tenantId): int
    {
        return (int) (DB::table('inventory_locations')->where('tenant_id', $tenantId)->value('id')
            ?? DB::table('inventory_locations')->insertGetId([
                'tenant_id' => $tenantId, 'code' => 'MAIN', 'name' => 'Main', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]));
    }

    protected function product(int $tenantId, string $sku, int $grossMinor = 127000): int
    {
        return (int) DB::table('catalog_products')->insertGetId([
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'name' => 'Product '.$sku,
            'type' => 'raw_material',
            'description' => null,
            'active' => true,
            'price_currency' => 'HUF',
            'sale_price_gross' => $grossMinor,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function stock(int $tenantId, int $productId, string $quantity): void
    {
        DB::table('inventory_stock_levels')->insert([
            'tenant_id' => $tenantId,
            'location_id' => $this->locationOf($tenantId),
            'product_id' => $productId,
            'quantity' => $quantity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function sale(int $tenantId, string $completedAt, int $grossMinor): void
    {
        DB::table('pos_sales')->insert([
            'tenant_id' => $tenantId,
            'location_id' => $this->locationOf($tenantId),
            'customer_id' => null,
            'currency_code' => 'HUF',
            'payment_method' => 'cash',
            'net_total' => $grossMinor,
            'vat_total' => 0,
            'gross_total' => $grossMinor,
            'paid_total' => $grossMinor,
            'change_total' => 0,
            'note' => null,
            'actor_id' => null,
            'completed_at' => $completedAt,
            'created_at' => $completedAt,
            'updated_at' => $completedAt,
        ]);
    }
}

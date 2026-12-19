<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\DB;

trait FeedsFixtures
{
    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner, PlanSlug $plan = PlanSlug::Business): array
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Feeds Store',
            'slug' => 'feeds-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, $plan);

        return [$tenantId, $this->addMember($tenantId, $role)];
    }

    protected function addMember(int $tenantId, SystemRole $role): User
    {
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

        return $user;
    }

    protected function actAsTenant(int $tenantId): void
    {
        $this->app->make(ManagesTenantContext::class)->set((string) $tenantId);
    }

    protected function product(int $tenantId, string $sku, ?int $grossMinor, string $currency = 'HUF', ?string $barcode = null, bool $active = true, ?string $name = null, ?string $description = null): int
    {
        $id = (int) DB::table('catalog_products')->insertGetId([
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'name' => $name ?? 'Product '.$sku,
            'type' => 'raw_material',
            'description' => $description,
            'active' => $active,
            'price_currency' => $grossMinor === null ? null : $currency,
            'sale_price_gross' => $grossMinor,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($barcode !== null) {
            DB::table('catalog_product_barcodes')->insert([
                'tenant_id' => $tenantId,
                'product_id' => $id,
                'barcode' => $barcode,
                'barcode_key' => str_pad($barcode, 14, '0', STR_PAD_LEFT),
                'is_primary' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $id;
    }

    protected function brandFor(int $tenantId, int $productId, string $name): void
    {
        $brandId = (int) DB::table('catalog_brands')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('catalog_products')->where('id', $productId)->update(['brand_id' => $brandId]);
    }

    protected function stockOf(int $tenantId, int $productId, string $quantity): void
    {
        $locationId = DB::table('inventory_locations')->where('tenant_id', $tenantId)->value('id')
            ?? DB::table('inventory_locations')->insertGetId([
                'tenant_id' => $tenantId, 'code' => 'MAIN', 'name' => 'Main', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);

        DB::table('inventory_stock_levels')->insert([
            'tenant_id' => $tenantId,
            'location_id' => (int) $locationId,
            'product_id' => $productId,
            'quantity' => $quantity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

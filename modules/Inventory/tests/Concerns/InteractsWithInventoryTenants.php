<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Inventory\Models\Location;
use Illuminate\Support\Facades\DB;

trait InteractsWithInventoryTenants
{
    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner, bool $withPlan = true): array
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Inventory Store',
            'slug' => 'inventory-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = $role === SystemRole::Owner
            ? User::factory()->withTwoFactor()->create()
            : User::factory()->create();

        $this->joinInventoryTenant($tenantId, $user, $role);

        if ($withPlan) {
            $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'premium', actor: 'test');
        }

        return [$tenantId, $user];
    }

    protected function joinInventoryTenant(int $tenantId, User $user, SystemRole $role): void
    {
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
    }

    protected function actAsTenant(int $tenantId): string
    {
        $key = 'inventory-selection-'.$tenantId.'-'.bin2hex(random_bytes(8));

        $this->app->make(ManagesTenantContext::class)->set((string) $tenantId);
        $this->withSession(['core.tenant' => ['tenant_id' => $tenantId, 'key' => $key]]);

        return $key;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createLocation(int $tenantId, array $attributes = []): Location
    {
        return Location::forTenant($tenantId, static fn (): Location => Location::query()->create(array_merge([
            'code' => 'LOC-'.bin2hex(random_bytes(4)),
            'name' => 'Main shop',
            'address_line1' => null,
            'address_line2' => null,
            'city' => null,
            'postal_code' => null,
            'active' => true,
        ], $attributes)));
    }

    /**
     * @return array{0: int, 1: string}
     */
    protected function createProduct(int $tenantId, string $sku = 'SKU-1', string $name = 'Test product'): array
    {
        $productId = (int) DB::table('catalog_products')->insertGetId([
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'name' => $name,
            'type' => 'finished_good',
            'description' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$productId, $sku];
    }

    protected function createStockLevel(int $tenantId, int $locationId, int $productId, string $quantity): void
    {
        DB::table('inventory_stock_levels')->insert([
            'tenant_id' => $tenantId,
            'location_id' => $locationId,
            'product_id' => $productId,
            'quantity' => $quantity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

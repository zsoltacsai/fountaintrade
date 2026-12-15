<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\EnablesCashManagement;
use Tests\Concerns\SeedsCoreVatReferenceData;

trait InteractsWithPosTenants
{
    use EnablesCashManagement;
    use SeedsCoreVatReferenceData;

    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner): array
    {
        $this->seedCoreVatReferenceData();

        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'POS Store',
            'slug' => 'pos-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->enableCashManagement($tenantId);

        $user = $this->addTenantMember($tenantId, $role);

        return [$tenantId, $user];
    }

    protected function addTenantMember(int $tenantId, SystemRole $role): User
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

        $this->withSession([
            'core.tenant' => [
                'tenant_id' => $tenantId,
                'key' => 'pos-selection-'.$tenantId.'-'.bin2hex(random_bytes(8)),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createLocation(int $tenantId, array $attributes = []): int
    {
        return (int) DB::table('inventory_locations')->insertGetId(array_merge([
            'tenant_id' => $tenantId,
            'code' => 'LOC-'.bin2hex(random_bytes(3)),
            'name' => 'Main location',
            'address_line1' => null,
            'address_line2' => null,
            'city' => null,
            'postal_code' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createProduct(int $tenantId, array $attributes = []): int
    {
        return (int) DB::table('catalog_products')->insertGetId(array_merge([
            'tenant_id' => $tenantId,
            'sku' => 'SKU-'.bin2hex(random_bytes(3)),
            'name' => 'Test product',
            'type' => 'finished_good',
            'description' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createCustomer(int $tenantId, array $attributes = []): int
    {
        return (int) DB::table('customers_customers')->insertGetId(array_merge([
            'tenant_id' => $tenantId,
            'name' => 'Test customer',
            'type' => 'private_person',
            'email' => null,
            'phone' => null,
            'tax_number' => null,
            'country_code' => 'HU',
            'postal_code' => null,
            'city' => null,
            'address_line' => null,
            'notes' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function setStock(int $tenantId, int $locationId, int $productId, string $quantity): void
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

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function salePayload(int $locationId, array $overrides = []): array
    {
        return array_replace([
            'location_id' => $locationId,
            'customer_id' => null,
            'payment_method' => 'cash',
            'cash_received' => '2000',
            'note' => null,
            'lines' => [[
                'product_sku' => null,
                'description' => 'Manual line',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_code' => 'standard',
            ]],
        ], $overrides);
    }
}

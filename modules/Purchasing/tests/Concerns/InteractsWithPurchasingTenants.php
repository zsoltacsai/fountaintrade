<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Purchasing\Models\Supplier;
use Illuminate\Support\Facades\DB;

trait InteractsWithPurchasingTenants
{
    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner, ?PlanSlug $plan = PlanSlug::Business): array
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Purchasing Store',
            'slug' => 'purchasing-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($plan !== null) {
            $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, $plan);
        }

        $user = $this->addMember($tenantId, $role);

        return [$tenantId, $user];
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

        $this->withSession([
            'core.tenant' => [
                'tenant_id' => $tenantId,
                'key' => 'purchasing-selection-'.$tenantId.'-'.bin2hex(random_bytes(8)),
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
            'code' => 'LOC-'.bin2hex(random_bytes(4)),
            'name' => 'Main shop',
            'address_line1' => null,
            'address_line2' => null,
            'city' => null,
            'postal_code' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function createProduct(int $tenantId, string $sku = 'COF-500', string $name = 'Coffee beans'): int
    {
        return (int) DB::table('catalog_products')->insertGetId([
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'name' => $name,
            'type' => 'finished_good',
            'description' => null,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createSupplier(int $tenantId, array $attributes = []): Supplier
    {
        return Supplier::forTenant($tenantId, static fn (): Supplier => Supplier::query()->create(array_merge([
            'name' => 'Supplier Co.',
            'tax_number' => null,
            'email' => null,
            'phone' => null,
            'country_code' => null,
            'postal_code' => null,
            'city' => null,
            'address_line' => null,
            'notes' => null,
            'active' => true,
        ], $attributes)));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function supplierPayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Supplier Co.',
            'tax_number' => '12345678-1-23',
            'email' => 'orders@example.com',
            'phone' => '+36 30 123 4567',
            'country_code' => 'hu',
            'postal_code' => '1051',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
            'notes' => null,
            'active' => true,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function receiptPayload(array $overrides = []): array
    {
        return array_replace([
            'supplier_id' => null,
            'location_id' => null,
            'note' => 'Delivery',
            'lines' => [[
                'product_sku' => 'COF-500',
                'quantity' => '2',
                'unit_cost' => '1000',
                'vat_rate_bp' => 2700,
            ]],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function orderPayload(int $supplierId, int $locationId, array $overrides = []): array
    {
        return array_replace([
            'supplier_id' => $supplierId,
            'location_id' => $locationId,
            'expected_on' => '2026-12-20',
            'note' => 'Weekly order',
            'lines' => [[
                'product_sku' => 'COF-500',
                'quantity' => '4',
                'unit_cost' => '1000',
                'vat_rate_bp' => 2700,
            ]],
        ], $overrides);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\DB;

trait InteractsWithManufacturingTenants
{
    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner, PlanSlug $plan = PlanSlug::Business): array
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Manufacturing Store',
            'slug' => 'manufacturing-store-'.bin2hex(random_bytes(4)),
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

        $this->withSession([
            'core.tenant' => [
                'tenant_id' => $tenantId,
                'key' => 'manufacturing-selection-'.$tenantId.'-'.bin2hex(random_bytes(8)),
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
            'name' => 'Workshop',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function createProduct(int $tenantId, string $sku, string $type = 'raw_material', bool $archived = false): int
    {
        return (int) DB::table('catalog_products')->insertGetId([
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'name' => 'Product '.$sku,
            'type' => $type,
            'description' => null,
            'active' => true,
            'deleted_at' => $archived ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function bomPayload(string $product, array $overrides = []): array
    {
        return array_replace([
            'product_sku' => $product,
            'output_quantity' => '1',
            'fulfilment' => 'make_to_stock',
            'lines' => [['component_sku' => 'FLOUR', 'quantity' => '0,5', 'loss_percent' => '10']],
        ], $overrides);
    }
}

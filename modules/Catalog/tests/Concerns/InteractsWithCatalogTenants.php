<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Concerns;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Models\ProductVariant;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Facades\DB;

trait InteractsWithCatalogTenants
{
    /**
     * @return array{0: int, 1: User}
     */
    protected function tenantWithMember(SystemRole $role = SystemRole::Owner): array
    {
        $tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'Catalog Store',
            'slug' => 'catalog-store-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = $role === SystemRole::Owner
            ? User::factory()->withTwoFactor()->create()
            : User::factory()->create();

        $this->joinCatalogTenant($tenantId, $user, $role);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'start', actor: 'test');

        return [$tenantId, $user];
    }

    protected function joinCatalogTenant(int $tenantId, User $user, SystemRole $role): void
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
        $key = 'catalog-selection-'.$tenantId.'-'.bin2hex(random_bytes(8));

        $this->app->make(ManagesTenantContext::class)->set((string) $tenantId);
        $this->withSession(['core.tenant' => ['tenant_id' => $tenantId, 'key' => $key]]);

        return $key;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createProduct(int $tenantId, array $attributes = []): Product
    {
        return Product::forTenant($tenantId, static fn (): Product => Product::query()->create(array_merge([
            'sku' => 'SKU-'.bin2hex(random_bytes(4)),
            'name' => 'Test product',
            'type' => ProductType::FinishedGood,
            'description' => null,
            'active' => true,
        ], $attributes)));
    }

    protected function createCategory(int $tenantId, string $name = 'Coffee'): ProductCategory
    {
        return ProductCategory::forTenant($tenantId, static fn (): ProductCategory => ProductCategory::query()->create([
            'name' => $name,
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createVariant(int $tenantId, Product $product, array $attributes = []): ProductVariant
    {
        return ProductVariant::forTenant($tenantId, static fn (): ProductVariant => ProductVariant::query()->create(array_merge([
            'product_id' => $product->id,
            'sku' => 'VAR-'.bin2hex(random_bytes(4)),
            'name' => 'Default variant',
            'size' => null,
            'color' => null,
            'active' => true,
        ], $attributes)));
    }
}

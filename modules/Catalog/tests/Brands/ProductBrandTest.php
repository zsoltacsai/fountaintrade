<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Brands;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Import\ProductImportTarget;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductBrand;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProductBrandTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    private function brand(int $tenantId, string $name = 'Acme'): ProductBrand
    {
        return ProductBrand::forTenant($tenantId, static fn (): ProductBrand => ProductBrand::query()->create(['name' => $name]));
    }

    public function test_a_manager_manages_brands_with_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.brands.store'), ['name' => '  Acme  '])
            ->assertRedirect(route('catalog.brands.index'))
            ->assertSessionHasNoErrors();

        $brand = ProductBrand::query()->firstOrFail();
        $this->assertSame('Acme', $brand->name);
        $this->assertSame($tenantId, $brand->tenant_id);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.brand.created', 'subject_id' => $brand->id, 'actor_id' => $manager->id]);

        $this->actingAs($manager)
            ->put(route('catalog.brands.update', ['brand' => $brand->id]), ['name' => 'Globex'])
            ->assertRedirect(route('catalog.brands.index'));
        $this->assertSame('Globex', $brand->refresh()->name);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.brand.updated', 'subject_id' => $brand->id]);

        $this->actingAs($manager)
            ->post(route('catalog.brands.store'), ['name' => 'Globex'])
            ->assertSessionHasErrors('name');

        $this->actingAs($manager)
            ->delete(route('catalog.brands.destroy', ['brand' => $brand->id]))
            ->assertRedirect(route('catalog.brands.index'));
        $this->assertNull(ProductBrand::query()->find($brand->id));
        $this->assertNotNull(ProductBrand::query()->onlyTrashed()->find($brand->id));
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.brand.archived', 'subject_id' => $brand->id]);
    }

    public function test_the_list_is_tenant_scoped_and_shows_product_counts(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $brandA = $this->brand($tenantA);
        $this->brand($tenantB, 'Other');
        $this->createProduct($tenantA, ['brand_id' => $brandA->id]);
        $this->actAsTenant($tenantA);

        $this->actingAs($manager)
            ->get(route('catalog.brands.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('catalog/Brands')
                ->has('brands', 1)
                ->where('brands.0.name', 'Acme')
                ->where('brands.0.products_count', 1));
    }

    public function test_a_cashier_cannot_manage_brands(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->get(route('catalog.brands.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('catalog.brands.store'), ['name' => 'Acme'])->assertForbidden();
    }

    public function test_a_product_takes_a_brand_of_its_own_tenant_only(): void
    {
        [$tenantA, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $own = $this->brand($tenantA);
        $foreign = $this->brand($tenantB, 'Foreign');
        $this->actAsTenant($tenantA);
        $payload = ['sku' => 'BR-1', 'name' => 'Branded', 'type' => ProductType::FinishedGood->value];

        $this->actingAs($manager)->postJson(route('catalog.products.store'), [...$payload, 'brand_id' => $foreign->id])
            ->assertUnprocessable()->assertJsonValidationErrors('brand_id');

        $this->actingAs($manager)->postJson(route('catalog.products.store'), [...$payload, 'brand_id' => $own->id])
            ->assertCreated()->assertJsonPath('product.brand_id', $own->id)->assertJsonPath('product.brand_name', 'Acme');

        $product = Product::query()->where('sku', 'BR-1')->firstOrFail();
        $this->assertSame($own->id, $this->app->make(ProductCatalog::class)->find($product->id)?->brandId);

        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $product->id]), ['sku' => 'BR-1', 'name' => 'Branded', 'type' => ProductType::FinishedGood->value])
            ->assertOk();
        $this->assertSame($own->id, $product->refresh()->brand_id);

        $this->actingAs($manager)->putJson(route('catalog.products.update', ['product' => $product->id]), ['sku' => 'BR-1', 'name' => 'Branded', 'type' => ProductType::FinishedGood->value, 'brand_id' => null])
            ->assertOk();
        $this->assertNull($product->refresh()->brand_id);
    }

    public function test_archiving_a_brand_keeps_the_reference_of_its_products(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $brand = $this->brand($tenantId);
        $product = $this->createProduct($tenantId, ['brand_id' => $brand->id]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->delete(route('catalog.brands.destroy', ['brand' => $brand->id]))->assertRedirect();

        $this->assertSame($brand->id, $product->refresh()->brand_id);
    }

    public function test_the_import_resolves_the_brand_and_rejects_an_unknown_one(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'start', actor: 'test');
        $this->actAsTenant($tenantId);
        $brand = $this->brand($tenantId);
        $target = $this->app->make(ProductImportTarget::class);
        $context = new ImportContext(runId: 3, actorId: null, mode: ImportMode::Apply);

        $known = $target->apply(new ImportRecord(2, ['sku' => 'IB-1', 'name' => 'One', 'brand' => 'acme']), $context);
        $unknown = $target->apply(new ImportRecord(3, ['sku' => 'IB-2', 'name' => 'Two', 'brand' => 'Nobody']), $context);

        $this->assertSame(ImportOutcome::Created, $known->outcome);
        $this->assertSame($brand->id, Product::query()->where('sku', 'IB-1')->value('brand_id'));
        $this->assertSame(ImportOutcome::Failed, $unknown->outcome);
        $this->assertSame('unknown_brand', $unknown->issues[0]->code);
        $this->assertNull(Product::query()->where('sku', 'IB-2')->first());
    }

    public function test_the_create_missing_option_creates_audited_lookups_only_when_applying(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'start', actor: 'test');
        $this->actAsTenant($tenantId);
        $target = $this->app->make(ProductImportTarget::class);
        $record = new ImportRecord(2, ['sku' => 'CM-1', 'name' => 'Created', 'brand' => 'Fresh Brand', 'category' => 'Fresh Category']);

        $plan = $target->plan($record, new ImportContext(5, null, ImportMode::Plan, ['create_missing' => 'on']));
        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertSame(0, ProductBrand::query()->count());
        $this->assertSame(0, ProductCategory::query()->count());

        $rejected = $target->plan($record, new ImportContext(5, null, ImportMode::Plan));
        $this->assertSame(ImportAction::Invalid, $rejected->action);

        $applied = $target->apply($record, new ImportContext(5, null, ImportMode::Apply, ['create_missing' => 'on']));
        $this->assertSame(ImportOutcome::Created, $applied->outcome);

        $product = Product::query()->where('sku', 'CM-1')->firstOrFail();
        $this->assertSame('Fresh Brand', $product->brand?->name);
        $this->assertSame('Fresh Category', $product->category?->name);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.brand.created', 'tenant_id' => $tenantId]);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.category.created', 'tenant_id' => $tenantId]);

        $again = $target->apply(new ImportRecord(3, ['sku' => 'CM-2', 'name' => 'Second', 'brand' => 'fresh brand']), new ImportContext(5, null, ImportMode::Apply, ['create_missing' => 'on']));
        $this->assertSame(ImportOutcome::Created, $again->outcome);
        $this->assertSame(1, ProductBrand::query()->count());
    }

    public function test_the_import_refuses_an_archived_product_and_reuses_an_archived_lookup_when_creating_missing(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'start', actor: 'test');
        $brand = $this->brand($tenantId, 'Old Brand');
        $product = $this->createProduct($tenantId, ['sku' => 'AR-1']);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->deleteJson(route('catalog.brands.destroy', ['brand' => $brand->id]))->assertOk();
        $this->actingAs($manager)->deleteJson(route('catalog.products.destroy', ['product' => $product->id]))->assertOk();
        $target = $this->app->make(ProductImportTarget::class);
        $context = new ImportContext(8, null, ImportMode::Apply, ['create_missing' => 'on']);

        $archived = $target->apply(new ImportRecord(2, ['sku' => 'ar-1', 'name' => 'Again']), $context);
        $reused = $target->apply(new ImportRecord(3, ['sku' => 'AR-2', 'name' => 'New', 'brand' => 'Old Brand']), $context);

        $this->assertSame(ImportOutcome::Failed, $archived->outcome);
        $this->assertSame('product_archived', $archived->issues[0]->code);
        $this->assertSame(ImportOutcome::Created, $reused->outcome);
        $this->assertSame($brand->id, Product::query()->where('sku', 'AR-2')->value('brand_id'));
        $this->assertNull(ProductBrand::query()->onlyTrashed()->find($brand->id));
    }

    public function test_the_import_plan_warns_that_applying_restores_an_archived_brand_or_category(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $brand = $this->brand($tenantId, 'Old Brand');
        $category = $this->createCategory($tenantId, 'Old Category');
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->deleteJson(route('catalog.brands.destroy', ['brand' => $brand->id]))->assertOk();
        $this->actingAs($manager)->deleteJson(route('catalog.categories.destroy', ['category' => $category->id]))->assertOk();
        $target = $this->app->make(ProductImportTarget::class);
        $record = new ImportRecord(2, ['sku' => 'WR-1', 'name' => 'Warned', 'brand' => 'Old Brand', 'category' => 'Old Category']);

        $plan = $target->plan($record, new ImportContext(9, null, ImportMode::Plan, ['create_missing' => 'on']));

        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertEqualsCanonicalizing(['brand_restored', 'category_restored'], array_map(static fn ($issue): string => $issue->code, $plan->issues));
        $this->assertNotNull(ProductBrand::query()->onlyTrashed()->find($brand->id));
        $this->assertNotNull(ProductCategory::query()->onlyTrashed()->find($category->id));
    }

    public function test_a_concurrent_creation_of_the_same_lookup_resolves_to_the_existing_row(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'start', actor: 'test');
        $this->actAsTenant($tenantId);
        $raced = false;
        ProductBrand::creating(function (ProductBrand $brand) use (&$raced, $tenantId): void {
            if ($raced) {
                return;
            }

            $raced = true;
            DB::table('catalog_brands')->insert(['tenant_id' => $tenantId, 'name' => $brand->name, 'created_at' => now(), 'updated_at' => now()]);
        });
        $target = $this->app->make(ProductImportTarget::class);

        $result = $target->apply(new ImportRecord(2, ['sku' => 'RC-1', 'name' => 'Raced', 'brand' => 'Raced Brand']), new ImportContext(6, null, ImportMode::Apply, ['create_missing' => 'on']));

        $this->assertTrue($raced);
        $this->assertSame(ImportOutcome::Created, $result->outcome);
        $this->assertSame(1, ProductBrand::query()->count());
        $this->assertSame(ProductBrand::query()->value('id'), Product::query()->where('sku', 'RC-1')->value('brand_id'));
    }
}

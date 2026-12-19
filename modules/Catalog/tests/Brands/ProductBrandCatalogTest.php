<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Brands;

use FountainTrade\Catalog\Contracts\ProductBrandCatalog;
use FountainTrade\Catalog\Contracts\ProductBrandData;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProductBrandCatalogTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
    }

    private function brand(int $tenantId, string $name, bool $deleted = false): int
    {
        return (int) DB::table('catalog_brands')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $name,
            'deleted_at' => $deleted ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_it_lists_the_brands_of_the_current_tenant_by_name(): void
    {
        $zed = $this->brand($this->tenantId, 'Zed');
        $acme = $this->brand($this->tenantId, 'Acme');

        $this->assertEquals([new ProductBrandData($acme, 'Acme'), new ProductBrandData($zed, 'Zed')], $this->app->make(ProductBrandCatalog::class)->all());
    }

    public function test_it_hides_archived_brands_and_other_tenants(): void
    {
        $this->brand($this->tenantId, 'Gone', true);
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $this->brand($otherTenant, 'Theirs');

        $this->assertSame([], $this->app->make(ProductBrandCatalog::class)->all());
    }
}

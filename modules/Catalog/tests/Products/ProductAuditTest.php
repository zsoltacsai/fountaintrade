<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProductAuditTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    public function test_creating_updating_and_archiving_a_product_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('catalog.products.store'), $this->payload('AUDIT-1'))
            ->assertRedirect(route('catalog.products.index'));

        $product = Product::withoutTenantScope()->where('sku', 'AUDIT-1')->firstOrFail();

        $created = $this->auditRow('catalog.product.created');

        $this->assertSame($tenantId, $created['tenant_id']);
        $this->assertSame($manager->id, $created['actor_id']);
        $this->assertSame('catalog_product', $created['subject_type']);
        $this->assertSame((string) $product->id, $created['subject_id']);

        $this->actingAs($manager)
            ->put(route('catalog.products.update', ['product' => $product->id]), $this->payload('AUDIT-1', [
                'name' => 'Audited rename',
                'type' => ProductType::SemiFinished->value,
            ]))
            ->assertRedirect(route('catalog.products.index'));

        $updatedContext = $this->auditContext('catalog.product.updated');

        $this->assertSame('Audited rename', $updatedContext['name'] ?? null);
        $this->assertSame(ProductType::SemiFinished->value, $updatedContext['type'] ?? null);

        $this->actingAs($manager)
            ->delete(route('catalog.products.destroy', ['product' => $product->id]))
            ->assertRedirect(route('catalog.products.index'));

        $deleted = $this->auditRow('catalog.product.archived');

        $this->assertSame($tenantId, $deleted['tenant_id']);
        $this->assertSame($manager->id, $deleted['actor_id']);
        $this->assertSame((string) $product->id, $deleted['subject_id']);
    }

    /**
     * @return array<string, mixed>
     */
    private function auditRow(string $action): array
    {
        $row = DB::table('core_audit_logs')->where('action', $action)->latest('id')->first();

        $this->assertNotNull($row, "Missing audit entry [{$action}].");

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function auditContext(string $action): array
    {
        $context = json_decode((string) ($this->auditRow($action)['context'] ?? ''), true, 16, JSON_THROW_ON_ERROR);

        $this->assertIsArray($context);

        /** @var array<string, mixed> $context */
        return $context;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(string $sku, array $overrides = []): array
    {
        return array_replace([
            'sku' => $sku,
            'name' => 'Audit product',
            'type' => ProductType::RawMaterial->value,
            'description' => null,
            'active' => true,
        ], $overrides);
    }
}

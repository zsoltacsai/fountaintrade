<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptDirectory;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use FountainTrade\Purchasing\Models\Receipt;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PurchasingContractTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    public function test_the_supplier_directory_lists_the_current_tenant_only(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $this->createSupplier($tenantB, ['name' => 'B supplier']);

        $this->actAsTenant($tenantA);
        $directory = $this->app->make(SupplierDirectory::class);

        $this->assertSame([], $directory->all());
        $this->assertNull($directory->find((int) Supplier::withoutTenantScope()->value('id')));
    }

    public function test_the_supplier_directory_returns_the_data_object(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $supplier = $this->createSupplier($tenantId, ['name' => 'Directory Supplier']);
        $this->actAsTenant($tenantId);

        $data = $this->app->make(SupplierDirectory::class)->find($supplier->id);

        $this->assertNotNull($data);
        $this->assertSame($tenantId, $data->tenantId);
        $this->assertSame('Directory Supplier', $data->name);
        $this->assertTrue($data->active);
        $this->assertCount(1, $this->app->make(SupplierDirectory::class)->all());
    }

    public function test_the_receipt_directory_returns_the_receipt_with_lines(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('purchasing.receipts.store'), $this->receiptPayload([
            'location_id' => $location,
        ]));

        $id = (int) Receipt::withoutTenantScope()->value('id');
        $directory = $this->app->make(PurchaseReceiptDirectory::class);
        $data = $directory->find($id);

        $this->assertNotNull($data);
        $this->assertSame($tenantId, $data->tenantId);
        $this->assertSame($location, $data->locationId);
        $this->assertSame(2540, $data->grossTotal);
        $this->assertCount(1, $data->lines);
        $this->assertCount(1, $directory->recent());
    }

    public function test_the_contracts_require_a_tenant_context(): void
    {
        $this->app->make(ManagesTenantContext::class)->clear();

        try {
            $this->app->make(SupplierDirectory::class)->all();
            $this->fail('The supplier directory must require a tenant context.');
        } catch (MissingTenantContext) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(MissingTenantContext::class);

        $this->app->make(PurchaseReceiptDirectory::class)->recent();
    }

    public function test_between_returns_only_the_receipts_of_the_period(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $location = $this->createLocation($tenantId);
        $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('purchasing.receipts.store'), $this->receiptPayload([
            'location_id' => $location,
        ]));

        $directory = $this->app->make(PurchaseReceiptDirectory::class);
        $today = CarbonImmutable::today();

        $this->assertCount(1, $directory->between($today, $today));
        $this->assertCount(0, $directory->between($today->subDays(7), $today->subDay()));
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests\Purchasing;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Tests\Concerns\InteractsWithPurchasingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SupplierManagementTest extends TestCase
{
    use InteractsWithPurchasingTenants;
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get(route('purchasing.index'))->assertRedirect(route('login'));
    }

    public function test_a_manager_sees_an_empty_list_and_can_manage(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('purchasing.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('purchasing/Index')
                ->has('suppliers', 0)
                ->has('receipts', 0)
                ->where('canManage', true)
                ->where('currency', 'HUF'));
    }

    public function test_a_supplier_is_created_normalized_and_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('purchasing.suppliers.store'), $this->supplierPayload([
                'country_code' => 'hu',
                'email' => ' Orders@Example.COM ',
            ]))
            ->assertRedirect(route('purchasing.index'))
            ->assertSessionHasNoErrors();

        $supplier = Supplier::withoutTenantScope()->firstOrFail();

        $this->assertSame($tenantId, $supplier->tenant_id);
        $this->assertSame('Supplier Co.', $supplier->name);
        $this->assertSame('HU', $supplier->country_code);
        $this->assertSame('orders@example.com', $supplier->email);
        $this->assertTrue($supplier->active);

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'purchasing.supplier.created',
            'tenant_id' => $tenantId,
            'subject_type' => 'purchasing_supplier',
            'subject_id' => $supplier->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_a_supplier_is_updated_and_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $supplier = $this->createSupplier($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->put(route('purchasing.suppliers.update', ['supplier' => $supplier->id]), $this->supplierPayload([
                'name' => 'Renamed Supplier',
                'active' => false,
            ]))
            ->assertRedirect(route('purchasing.index'))
            ->assertSessionHasNoErrors();

        $supplier->refresh();

        $this->assertSame('Renamed Supplier', $supplier->name);
        $this->assertFalse($supplier->active);
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'purchasing.supplier.updated',
            'tenant_id' => $tenantId,
            'subject_id' => $supplier->id,
        ]);
    }

    public function test_a_supplier_is_deleted_and_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $supplier = $this->createSupplier($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->delete(route('purchasing.suppliers.destroy', ['supplier' => $supplier->id]))
            ->assertRedirect(route('purchasing.index'));

        $this->assertNull(Supplier::withoutTenantScope()->find($supplier->id));
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'purchasing.supplier.deleted',
            'tenant_id' => $tenantId,
        ]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidSuppliers(): iterable
    {
        yield 'missing name' => [['name' => ''], 'name'];
        yield 'invalid email' => [['email' => 'not-an-email'], 'email'];
        yield 'country too long' => [['country_code' => 'HUN'], 'country_code'];
        yield 'tax number too long' => [['tax_number' => str_repeat('9', 33)], 'tax_number'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidSuppliers')]
    public function test_invalid_supplier_input_is_rejected(array $overrides, string $field): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('purchasing.suppliers.store'), $this->supplierPayload($overrides))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, Supplier::withoutTenantScope()->count());
    }

    public function test_suppliers_are_isolated_between_tenants(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->post(route('purchasing.suppliers.store'), $this->supplierPayload(['name' => 'B supplier']));
        $foreignId = (int) Supplier::withoutTenantScope()->value('id');

        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->getJson(route('purchasing.index'))
            ->assertOk()
            ->assertJsonCount(0, 'suppliers');

        $this->actingAs($managerA)
            ->putJson(route('purchasing.suppliers.update', ['supplier' => $foreignId]), $this->supplierPayload(['name' => 'Hijacked']))
            ->assertNotFound();
        $this->actingAs($managerA)
            ->deleteJson(route('purchasing.suppliers.destroy', ['supplier' => $foreignId]))
            ->assertNotFound();

        $this->assertSame('B supplier', Supplier::withoutTenantScope()->value('name'));
    }

    public function test_the_supplier_endpoint_returns_json(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('purchasing.suppliers.store'), $this->supplierPayload())
            ->assertCreated()
            ->assertJsonPath('supplier.name', 'Supplier Co.')
            ->assertJsonPath('supplier.countryCode', 'HU');
    }
}

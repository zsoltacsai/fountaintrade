<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CustomerTenantIsolationTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    public function test_a_tenant_does_not_see_the_customers_of_another_tenant(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCustomer($tenantA, ['name' => 'A customer']);
        $this->createCustomer($tenantB, ['name' => 'B customer']);
        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->getJson(route('customers.index'))
            ->assertOk()
            ->assertJsonCount(1, 'customers')
            ->assertJsonPath('customers.0.name', 'A customer');
    }

    public function test_a_foreign_customer_cannot_be_updated_or_deleted_over_http(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreign = $this->createCustomer($tenantB, ['name' => 'B customer']);
        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->putJson(route('customers.update', ['customer' => $foreign->id]), [
                'name' => 'Hijacked',
                'type' => CustomerType::PrivatePerson->value,
            ])
            ->assertNotFound();

        $this->actingAs($managerA)
            ->deleteJson(route('customers.destroy', ['customer' => $foreign->id]))
            ->assertNotFound();

        $foreign->refresh();

        $this->assertSame('B customer', $foreign->name);
    }

    public function test_the_same_email_can_exist_in_two_tenants(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);

        $this->createCustomer($tenantA, ['email' => 'shared@example.com']);
        $this->createCustomer($tenantB, ['email' => 'shared@example.com']);

        $this->assertSame(2, Customer::withoutTenantScope()->where('email', 'shared@example.com')->count());
    }
}

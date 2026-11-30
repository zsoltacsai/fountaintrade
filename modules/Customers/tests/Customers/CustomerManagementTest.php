<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CustomerManagementTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get(route('customers.index'))->assertRedirect(route('login'));
    }

    public function test_a_manager_sees_only_the_customers_of_the_current_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCustomer($tenantId, ['name' => 'Kovács Anna', 'type' => CustomerType::PrivatePerson]);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->get(route('customers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('customers/Index')
                ->has('customers', 1)
                ->where('customers.0.name', 'Kovács Anna')
                ->where('customers.0.type', CustomerType::PrivatePerson->value)
                ->where('customers.0.country_code', 'HU')
                ->where('canManage', true)
                ->has('types', 4)
                ->has('countries'));
    }

    public function test_a_manager_creates_a_customer_in_the_current_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('customers.store'), $this->payload([
                'name' => 'Példa Kft.',
                'type' => CustomerType::DomesticCompany->value,
                'tax_number' => '12345678-1-23',
            ]))
            ->assertRedirect(route('customers.index'))
            ->assertSessionHasNoErrors();

        $customer = Customer::withoutTenantScope()->where('name', 'Példa Kft.')->firstOrFail();

        $this->assertSame($tenantId, $customer->tenant_id);
        $this->assertSame(CustomerType::DomesticCompany, $customer->type);
        $this->assertSame('12345678-1-23', $customer->tax_number);
        $this->assertSame('HU', $customer->country_code);
        $this->assertTrue($customer->active);
    }

    public function test_the_client_cannot_choose_the_tenant_of_a_customer(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$foreignTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('customers.store'), $this->payload([
                'name' => 'Tenant smuggler',
                'tenant_id' => $foreignTenantId,
            ]))
            ->assertRedirect(route('customers.index'));

        $customer = Customer::withoutTenantScope()->where('name', 'Tenant smuggler')->firstOrFail();

        $this->assertSame($tenantId, $customer->tenant_id);
    }

    public function test_the_country_code_is_normalized_to_upper_case(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('customers.store'), $this->payload(['country_code' => 'de']))
            ->assertRedirect(route('customers.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('DE', Customer::withoutTenantScope()->where('name', 'Példa Vevő')->firstOrFail()->country_code);
    }

    public function test_a_manager_updates_a_customer(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Old name']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->put(route('customers.update', ['customer' => $customer->id]), $this->payload([
                'name' => 'New name',
                'type' => CustomerType::EuCompany->value,
                'email' => 'billing@example.com',
                'notes' => null,
                'active' => false,
            ]))
            ->assertRedirect(route('customers.index'))
            ->assertSessionHasNoErrors();

        $customer->refresh();

        $this->assertSame('New name', $customer->name);
        $this->assertSame(CustomerType::EuCompany, $customer->type);
        $this->assertSame('billing@example.com', $customer->email);
        $this->assertNull($customer->notes);
        $this->assertFalse($customer->active);
    }

    public function test_a_manager_deletes_a_customer(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->delete(route('customers.destroy', ['customer' => $customer->id]))
            ->assertRedirect(route('customers.index'));

        $this->assertNull(Customer::withoutTenantScope()->find($customer->id));
    }

    public function test_the_search_term_is_kept_after_deleting_a_customer(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Béta Bt.']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->delete(route('customers.destroy', ['customer' => $customer->id, 'q' => 'Béta']))
            ->assertRedirect(route('customers.index', ['q' => 'Béta']));
    }

    public function test_the_search_term_is_kept_after_creating_a_customer(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('customers.store', ['q' => 'Béta']), $this->payload())
            ->assertRedirect(route('customers.index', ['q' => 'Béta']));
    }

    public function test_the_search_term_is_kept_after_updating_a_customer(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Béta Bt.']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->put(
                route('customers.update', ['customer' => $customer->id, 'q' => 'Béta']),
                $this->payload(['name' => 'Béta Bt.']),
            )
            ->assertRedirect(route('customers.index', ['q' => 'Béta']));
    }

    public function test_the_search_term_is_capped_at_one_hundred_characters(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('customers.index', ['q' => str_repeat('a', 150)]))
            ->assertOk()
            ->assertJsonPath('search', str_repeat('a', 100));
    }

    public function test_the_list_can_be_searched_by_name(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCustomer($tenantId, ['name' => 'Alfa Kft.']);
        $this->createCustomer($tenantId, ['name' => 'Béta Bt.', 'city' => 'Szeged']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->getJson(route('customers.index', ['q' => 'Béta']))
            ->assertOk()
            ->assertJsonCount(1, 'customers')
            ->assertJsonPath('customers.0.name', 'Béta Bt.')
            ->assertJsonPath('search', 'Béta');
    }

    public function test_a_cashier_cannot_view_or_manage_customers(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->getJson(route('customers.index'))->assertForbidden();
        $this->actingAs($cashier)->postJson(route('customers.store'), $this->payload())->assertForbidden();
    }

    public function test_an_accountant_cannot_view_or_manage_customers(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)->getJson(route('customers.index'))->assertForbidden();
        $this->actingAs($accountant)->postJson(route('customers.store'), $this->payload())->assertForbidden();
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidCustomers(): iterable
    {
        yield 'missing name' => [['name' => ''], 'name'];
        yield 'missing type' => [['type' => null], 'type'];
        yield 'unknown type' => [['type' => 'company'], 'type'];
        yield 'invalid email' => [['email' => 'not-an-email'], 'email'];
        yield 'country too long' => [['country_code' => 'HUN'], 'country_code'];
        yield 'unknown country' => [['country_code' => 'ZZ'], 'country_code'];
        yield 'phone too long' => [['phone' => str_repeat('1', 33)], 'phone'];
        yield 'postal code too long' => [['postal_code' => str_repeat('1', 17)], 'postal_code'];
        yield 'city too long' => [['city' => str_repeat('a', 121)], 'city'];
        yield 'notes too long' => [['notes' => str_repeat('a', 5001)], 'notes'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidCustomers')]
    public function test_invalid_customer_input_is_rejected(array $overrides, string $field): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('customers.store'), array_replace($this->payload(), $overrides))
            ->assertSessionHasErrors($field);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Példa Vevő',
            'type' => CustomerType::PrivatePerson->value,
            'email' => 'vevo@example.com',
            'phone' => '+36 30 123 4567',
            'tax_number' => null,
            'country_code' => 'HU',
            'postal_code' => '1051',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
            'notes' => 'Megjegyzés',
            'active' => true,
        ], $overrides);
    }
}

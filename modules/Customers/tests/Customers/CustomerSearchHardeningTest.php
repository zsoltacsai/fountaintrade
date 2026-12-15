<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CustomerSearchHardeningTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    public function test_like_wildcards_in_the_list_search_are_literal(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->createCustomer($tenantId, ['name' => 'Nagy 100% Kft.']);
        $this->createCustomer($tenantId, ['name' => 'Snake_case Bt.']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('customers.index', ['q' => '%']))
            ->assertJsonCount(1, 'customers')
            ->assertJsonPath('customers.0.name', 'Nagy 100% Kft.');

        $this->actingAs($manager)->getJson(route('customers.index', ['q' => '_____']))
            ->assertJsonCount(0, 'customers');

        $this->actingAs($manager)->getJson(route('customers.index', ['q' => 'ake_ca']))
            ->assertJsonCount(1, 'customers');

        $this->actingAs($manager)->getJson(route('customers.index', ['q' => '\\']))
            ->assertJsonCount(0, 'customers');
    }

    public function test_like_wildcards_in_the_directory_search_are_literal(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->createCustomer($tenantId, ['name' => 'Nagy 100% Kft.']);
        $this->actAsTenant($tenantId);

        $directory = $this->app->make(CustomerDirectory::class);

        $this->assertCount(1, $directory->search('%'));
        $this->assertSame([], $directory->search('_____'));
    }

    public function test_a_non_numeric_identifier_does_not_resolve_to_a_customer(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->actAsTenant($tenantId);

        $directory = $this->app->make(CustomerDirectory::class);

        $this->assertNull($directory->find($customer->id.'abc'));
        $this->assertNull($directory->find(' '.$customer->id));
        $this->assertSame($customer->id, $directory->find((string) $customer->id)?->id);
        $this->assertSame($customer->id, $directory->find($customer->id)?->id);
    }
}

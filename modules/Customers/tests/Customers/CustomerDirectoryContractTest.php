<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CustomerDirectoryContractTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    public function test_find_returns_the_customer_of_the_current_tenant(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Contract customer']);
        $this->actAsTenant($tenantId);

        $data = $this->app->make(CustomerDirectory::class)->find($customer->id);

        $this->assertNotNull($data);
        $this->assertSame($customer->id, $data->id);
        $this->assertSame($tenantId, $data->tenantId);
        $this->assertSame('Contract customer', $data->name);
        $this->assertSame(CustomerType::PrivatePerson, $data->type);
        $this->assertSame('HU', $data->countryCode);
    }

    public function test_find_returns_null_for_a_customer_of_another_tenant(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $foreign = $this->createCustomer($tenantB, ['name' => 'B customer']);
        $this->actAsTenant($tenantA);

        $this->assertNull($this->app->make(CustomerDirectory::class)->find($foreign->id));
    }

    public function test_search_returns_only_the_current_tenants_matches(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCustomer($tenantA, ['name' => 'Gamma Kft.']);
        $this->createCustomer($tenantB, ['name' => 'Gamma Bt.']);
        $this->actAsTenant($tenantA);

        $results = $this->app->make(CustomerDirectory::class)->search('Gamma');

        $this->assertCount(1, $results);
        $this->assertSame('Gamma Kft.', $results[0]->name);
    }

    public function test_search_matches_the_tax_number_with_or_without_separators(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCustomer($tenantId, ['name' => 'Tax customer', 'tax_number' => '12345678-2-42', 'tax_number_key' => '12345678242']);
        $this->createCustomer($tenantId, ['name' => 'Other customer', 'tax_number' => '87654321-1-13', 'tax_number_key' => '87654321113']);
        $this->actAsTenant($tenantId);
        $directory = $this->app->make(CustomerDirectory::class);

        $this->assertSame(['Tax customer'], array_map(static fn ($customer): string => $customer->name, $directory->search('12345678-2-42')));
        $this->assertSame(['Tax customer'], array_map(static fn ($customer): string => $customer->name, $directory->search('12345678242')));
        $this->assertSame(['Tax customer'], array_map(static fn ($customer): string => $customer->name, $directory->search('1234 5678')));
    }

    public function test_search_does_not_match_the_tax_number_with_a_very_short_term(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCustomer($tenantId, ['name' => 'Tax customer', 'tax_number' => '12345678-2-42', 'tax_number_key' => '12345678242']);
        $this->actAsTenant($tenantId);

        $this->assertSame([], $this->app->make(CustomerDirectory::class)->search('12'));
    }

    public function test_search_with_a_blank_term_returns_no_results(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCustomer($tenantId);
        $this->actAsTenant($tenantId);

        $this->assertSame([], $this->app->make(CustomerDirectory::class)->search('   '));
    }

    public function test_the_contract_requires_a_tenant_context(): void
    {
        $directory = $this->app->make(CustomerDirectory::class);

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);

        $directory->find(1);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerInputNormalizer;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CustomerValidationAndListingTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function company(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Cég Kft.',
            'type' => CustomerType::DomesticCompany->value,
            'tax_number' => '12345676-2-42',
            'country_code' => 'HU',
        ], $overrides);
    }

    private function seedBulk(int $tenantId, int $count): void
    {
        $rows = [];

        for ($index = 1; $index <= $count; $index++) {
            $rows[] = [
                'tenant_id' => $tenantId,
                'name' => sprintf('Bulk %04d', $index),
                'type' => CustomerType::PrivatePerson->value,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('customers_customers')->insert($chunk);
        }
    }

    public function test_a_disabled_customers_module_blocks_every_route(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId);
        $this->actAsTenant($tenantId);
        $this->app->make(Entitlements::class)->disableModuleForTenant($tenantId, 'customers');

        $this->actingAs($manager)->getJson(route('customers.index'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('customers.store'), $this->company())->assertForbidden();
        $this->actingAs($manager)->putJson(route('customers.update', ['customer' => $customer->id]), $this->company())->assertForbidden();
        $this->actingAs($manager)->deleteJson(route('customers.destroy', ['customer' => $customer->id]))->assertForbidden();

        $this->assertDatabaseHas('customers_customers', ['id' => $customer->id]);
    }

    public function test_the_directory_search_is_empty_while_the_module_is_disabled(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->actAsTenant($tenantId);

        $directory = $this->app->make(CustomerDirectory::class);
        $this->assertCount(1, $directory->search('Kiss'));

        $this->app->make(Entitlements::class)->disableModuleForTenant($tenantId, 'customers');

        $this->assertSame([], $directory->search('Kiss'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidTaxNumbers(): iterable
    {
        yield 'free text' => [['tax_number' => 'nem adoszam !!!'], 'tax_number'];
        yield 'domestic company with a short number' => [['tax_number' => '1234567-1-23'], 'tax_number'];
        yield 'domestic company with letters' => [['tax_number' => '1234567A-1-23'], 'tax_number'];
        yield 'eu company with another country prefix' => [['type' => 'eu_company', 'country_code' => 'DE', 'tax_number' => 'HU99'], 'tax_number'];
        yield 'seventeen sharp s' => [['type' => 'third_country_company', 'country_code' => null, 'tax_number' => str_repeat('ß', 17)], 'tax_number'];
        yield 'domestic company with a wrong check digit' => [['tax_number' => '12345678-2-42'], 'tax_number'];
        yield 'domestic company with a wrong check digit and a country prefix' => [['tax_number' => 'HU12345678'], 'tax_number'];
        yield 'hungarian eu company with a wrong check digit' => [['type' => 'eu_company', 'country_code' => 'HU', 'tax_number' => 'HU12345678'], 'tax_number'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidTaxNumbers')]
    public function test_an_invalid_tax_number_is_rejected_with_a_validation_error(array $overrides, string $field): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        DB::table('core_countries')->where('code', 'DE')->update(['tax_id_format' => json_encode(['eu_vat_pattern' => '^DE\d{9}$'])]);

        $this->actingAs($manager)
            ->postJson(route('customers.store'), $this->company($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertSame(0, Customer::withoutTenantScope()->count());
    }

    public function test_well_formed_tax_numbers_are_accepted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        DB::table('core_countries')->where('code', 'DE')->update(['tax_id_format' => json_encode(['eu_vat_pattern' => '^DE\d{9}$'])]);

        $this->actingAs($manager)->postJson(route('customers.store'), $this->company())->assertCreated();
        $this->actingAs($manager)->postJson(route('customers.store'), $this->company(['name' => 'Másik Kft.', 'tax_number' => '98765434-1-23']))->assertCreated();
        $this->actingAs($manager)->postJson(route('customers.store'), $this->company(['name' => 'Gmbh', 'type' => 'eu_company', 'country_code' => 'DE', 'tax_number' => 'DE 123 456 789']))->assertCreated();
    }

    public function test_a_duplicate_tax_number_is_rejected_with_a_conflict(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson(route('customers.store'), $this->company())
            ->assertCreated()
            ->assertJsonPath('warnings', []);

        $this->actingAs($manager)->postJson(route('customers.store'), $this->company(['name' => 'Ugyanaz', 'tax_number' => '12345676242']))
            ->assertConflict()
            ->assertJsonPath('reason', 'duplicate_tax_number')
            ->assertJsonValidationErrors('tax_number');

        $this->assertSame(1, Customer::withoutTenantScope()->where('tax_number_key', '12345676242')->count());
    }

    public function test_a_legacy_duplicate_is_still_editable_and_reported_with_a_warning(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $first = $this->createCustomer($tenantId, ['name' => 'Első', 'type' => CustomerType::DomesticCompany, 'tax_number' => '12345676-2-42', 'tax_number_key' => '12345676242']);
        $second = $this->createCustomer($tenantId, ['name' => 'Második', 'type' => CustomerType::DomesticCompany, 'tax_number' => '12345676-2-42', 'tax_number_key' => '12345676242']);

        $this->actingAs($manager)->putJson(route('customers.update', $second), $this->company(['name' => 'Második Kft.']))
            ->assertOk()
            ->assertJsonPath('warnings.0', 'duplicate_tax_number');

        $this->assertSame('Második Kft.', $second->refresh()->name);
        $this->assertNull($second->tax_number_claim);
        $this->assertSame($first->tax_number_key, $second->tax_number_key);
    }

    public function test_an_unchanged_legacy_tax_number_with_a_wrong_check_digit_does_not_block_other_edits(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $legacy = $this->createCustomer($tenantId, ['name' => 'Régi', 'type' => CustomerType::DomesticCompany, 'tax_number' => '12345678-2-42', 'tax_number_key' => '12345678242']);

        $this->actingAs($manager)->putJson(route('customers.update', $legacy), $this->company(['name' => 'Régi Kft.', 'tax_number' => '12345678-2-42']))
            ->assertOk();

        $this->actingAs($manager)->putJson(route('customers.update', $legacy), $this->company(['name' => 'Régi Kft.', 'tax_number' => '12345678-2-43']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tax_number');
    }

    public function test_a_json_number_is_stored_as_text_and_not_dropped(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson(route('customers.store'), [
            'name' => 'Numeric',
            'type' => CustomerType::DomesticCompany->value,
            'tax_number' => 12345676242,
            'phone' => 36301234567,
            'postal_code' => 1051,
        ])->assertCreated();

        $customer = Customer::withoutTenantScope()->where('name', 'Numeric')->firstOrFail();
        $this->assertSame('12345676242', $customer->tax_number);
        $this->assertSame('36301234567', $customer->phone);
        $this->assertSame('1051', $customer->postal_code);
    }

    public function test_a_non_scalar_value_is_a_validation_error_not_a_silent_null(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->postJson(route('customers.store'), [
            'name' => 'Broken',
            'type' => CustomerType::PrivatePerson->value,
            'phone' => ['36', '30'],
            'city' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['phone', 'city']);
    }

    public function test_the_normalizer_turns_whole_numbers_into_text(): void
    {
        $normalized = (new CustomerInputNormalizer)->normalize(['name' => 'X', 'phone' => 36301234567.0, 'postal_code' => 1051]);

        $this->assertSame('36301234567', $normalized['phone']);
        $this->assertSame('1051', $normalized['postal_code']);
    }

    public function test_the_list_is_paginated_with_a_documented_upper_bound(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->seedBulk($tenantId, 230);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('customers.index'))
            ->assertOk()
            ->assertJsonCount(50, 'customers')
            ->assertJsonPath('pagination.total', 230)
            ->assertJsonPath('pagination.last_page', 5)
            ->assertJsonPath('customers.0.name', 'Bulk 0001');

        $this->actingAs($manager)->getJson(route('customers.index', ['page' => 5]))
            ->assertJsonCount(30, 'customers');

        $this->actingAs($manager)->getJson(route('customers.index', ['per_page' => 100000]))
            ->assertJsonCount(100, 'customers')
            ->assertJsonPath('pagination.per_page', 100);

        $this->actingAs($manager)->getJson(route('customers.index', ['per_page' => 'abc']))
            ->assertJsonPath('pagination.per_page', 50);
    }

    public function test_the_search_is_paginated_too_and_an_out_of_range_page_redirects_to_the_last_one(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->seedBulk($tenantId, 120);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('customers.index', ['q' => 'Bulk 01']))
            ->assertJsonPath('pagination.total', 21);

        $this->actingAs($manager)->get(route('customers.index', ['page' => 99]))
            ->assertRedirect(route('customers.index', ['page' => 3]));
    }

    public function test_the_inertia_page_carries_the_pagination(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->seedBulk($tenantId, 60);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->get(route('customers.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('customers', 50)
                ->where('pagination.total', 60)
                ->where('pagination.last_page', 2));
    }
}

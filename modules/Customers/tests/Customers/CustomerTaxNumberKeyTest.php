<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Events\CustomerCreated;
use FountainTrade\Customers\Events\CustomerUpdated;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerInputNormalizer;
use FountainTrade\Customers\Services\CustomerTaxKeyRepair;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CustomerTaxNumberKeyTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function taxNumbers(): iterable
    {
        yield 'null' => [null, null];
        yield 'dashes' => ['12345678-1-23', '12345678123'];
        yield 'spaces and nbsp' => [" 12345678 \u{00A0}1 23 ", '12345678123'];
        yield 'en dash' => ["12345678\u{2013}1\u{2013}23", '12345678123'];
        yield 'letters are uppercased' => ['hu12345678', 'HU12345678'];
    }

    #[DataProvider('taxNumbers')]
    public function test_the_tax_number_key_ignores_formatting(?string $taxNumber, ?string $expected): void
    {
        $this->assertSame($expected, CustomerInputNormalizer::taxNumberKey($taxNumber));
    }

    public function test_the_email_key_is_lowercase_and_null_when_blank(): void
    {
        $this->assertSame('anna@example.com', CustomerInputNormalizer::emailKey('  Anna@Example.COM '));
        $this->assertNull(CustomerInputNormalizer::emailKey('   '));
        $this->assertNull(CustomerInputNormalizer::emailKey(null));
    }

    public function test_the_form_writes_the_key_and_keeps_the_displayed_tax_number(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->post(route('customers.store'), [
            'name' => 'Key customer',
            'type' => CustomerType::DomesticCompany->value,
            'tax_number' => '12345678-1-23',
            'country_code' => 'HU',
        ])->assertRedirect(route('customers.index'));

        $customer = Customer::withoutTenantScope()->where('name', 'Key customer')->firstOrFail();
        $this->assertSame('12345678-1-23', $customer->tax_number);
        $this->assertSame('12345678123', $customer->tax_number_key);

        $this->actingAs($manager)->put(route('customers.update', ['customer' => $customer->id]), [
            'name' => 'Key customer',
            'type' => CustomerType::DomesticCompany->value,
            'tax_number' => '98765432-2-11',
            'country_code' => 'HU',
        ])->assertRedirect(route('customers.index'));

        $this->assertSame('98765432211', $customer->refresh()->tax_number_key);
    }

    public function test_the_import_run_id_is_optional_on_the_events_and_only_audited_when_present(): void
    {
        $plain = new CustomerCreated(1, 2, 'Anna', CustomerType::PrivatePerson, 3, now()->toImmutable());
        $imported = new CustomerUpdated(1, 2, 'Anna', CustomerType::PrivatePerson, 3, now()->toImmutable(), 55);

        $this->assertNull($plain->importRunId);
        $this->assertArrayNotHasKey('import_run_id', $plain->toAuditContext());
        $this->assertSame(55, $imported->toAuditContext()['import_run_id'] ?? null);
    }

    public function test_the_backfill_command_fills_missing_keys_and_leaves_set_ones(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $legacy = $this->createCustomer($tenantId, ['name' => 'Legacy', 'tax_number' => '12345678-1-23']);
        $set = $this->createCustomer($tenantId, ['name' => 'Set', 'tax_number' => '11111111-1-11', 'tax_number_key' => 'KEPT']);
        $none = $this->createCustomer($tenantId, ['name' => 'None']);
        DB::table('customers_customers')->whereIn('id', [$legacy->id, $none->id])->update(['tax_number_key' => null]);

        $this->assertSame(0, Artisan::call('ft:customers:backfill-tax-number-key'));

        $this->assertSame('12345678123', DB::table('customers_customers')->where('id', $legacy->id)->value('tax_number_key'));
        $this->assertSame('KEPT', DB::table('customers_customers')->where('id', $set->id)->value('tax_number_key'));
        $this->assertNull(DB::table('customers_customers')->where('id', $none->id)->value('tax_number_key'));
    }

    public function test_the_lazy_repair_fixes_rows_written_without_a_key_for_one_tenant_only(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $a = $this->createCustomer($tenantA, ['name' => 'A', 'tax_number' => '12345678-1-23']);
        $b = $this->createCustomer($tenantB, ['name' => 'B', 'tax_number' => '12345678-1-23']);
        DB::table('customers_customers')->whereIn('id', [$a->id, $b->id])->update(['tax_number_key' => null]);

        $this->actAsTenant($tenantA);
        $this->app->make(CustomerTaxKeyRepair::class)->ensure($tenantA);

        $this->assertSame('12345678123', DB::table('customers_customers')->where('id', $a->id)->value('tax_number_key'));
        $this->assertNull(DB::table('customers_customers')->where('id', $b->id)->value('tax_number_key'));
    }
}

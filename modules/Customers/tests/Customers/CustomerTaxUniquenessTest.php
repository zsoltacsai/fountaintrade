<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubjectRights;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Exceptions\TaxNumberAlreadyUsed;
use FountainTrade\Customers\Import\CustomerImportTarget;
use FountainTrade\Customers\Jobs\BackfillCustomerTaxNumberClaim;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerDeletion;
use FountainTrade\Customers\Services\CustomerWriter;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CustomerTaxUniquenessTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    private const string TAX_NUMBER = '12345676-2-42';

    private const string TAX_KEY = '12345676242';

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{name: string, type: CustomerType, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}
     */
    private function attributes(array $overrides = []): array
    {
        /** @var array{name: string, type: CustomerType, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool} $attributes */
        $attributes = array_merge([
            'name' => 'Cég Kft.',
            'type' => CustomerType::DomesticCompany,
            'tax_number' => self::TAX_NUMBER,
            'country_code' => 'HU',
        ], $overrides);

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Cég Kft.',
            'type' => CustomerType::DomesticCompany->value,
            'tax_number' => self::TAX_NUMBER,
            'country_code' => 'HU',
        ], $overrides);
    }

    private function writer(): CustomerWriter
    {
        return $this->app->make(CustomerWriter::class);
    }

    /**
     * @return array{0: int, 1: User}
     */
    private function tenantInContext(): array
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        return [$tenantId, $manager];
    }

    public function test_the_writer_claims_the_normalized_tax_number(): void
    {
        $this->tenantInContext();

        $company = $this->writer()->create($this->attributes(), null);
        $private = $this->writer()->create($this->attributes(['name' => 'Kiss Anna', 'type' => CustomerType::PrivatePerson, 'tax_number' => null]), null);

        $this->assertSame(self::TAX_KEY, $company->refresh()->tax_number_claim);
        $this->assertNull($private->refresh()->tax_number_claim);
    }

    public function test_the_same_number_is_rejected_in_any_formatting_and_the_tables_stay_unchanged(): void
    {
        $this->tenantInContext();
        $this->writer()->create($this->attributes(), null);

        foreach (['12345676242', '12345676 2 42', '12345676-2-42'] as $variant) {
            try {
                $this->writer()->create($this->attributes(['name' => 'Másik', 'tax_number' => $variant]), null);
                $this->fail('The duplicated tax number was accepted: '.$variant);
            } catch (TaxNumberAlreadyUsed) {
                $this->assertSame(1, Customer::withoutTenantScope()->count());
            }
        }
    }

    public function test_the_same_number_is_free_in_another_tenant(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);

        $this->actAsTenant($tenantA);
        $this->writer()->create($this->attributes(), null);

        $this->actAsTenant($tenantB);
        $second = $this->writer()->create($this->attributes(), null);

        $this->assertSame($tenantB, $second->tenant_id);
    }

    public function test_changing_to_a_taken_number_is_rejected_and_the_row_stays_as_it_was(): void
    {
        $this->tenantInContext();
        $this->writer()->create($this->attributes(), null);
        $other = $this->writer()->create($this->attributes(['name' => 'Más Kft.', 'tax_number' => '98765434-1-23']), null);

        try {
            $this->writer()->update($other, $this->attributes(['name' => 'Más Kft.', 'tax_number' => self::TAX_NUMBER]), null);
            $this->fail('The taken tax number was accepted on update.');
        } catch (TaxNumberAlreadyUsed) {
            $other->refresh();
            $this->assertSame('98765434123', $other->tax_number_key);
            $this->assertSame('98765434123', $other->tax_number_claim);
        }
    }

    public function test_changing_or_clearing_the_number_frees_the_old_one(): void
    {
        $this->tenantInContext();
        $first = $this->writer()->create($this->attributes(), null);

        $this->writer()->update($first, $this->attributes(['tax_number' => '98765434-1-23']), null);
        $this->writer()->create($this->attributes(['name' => 'Új Kft.']), null);

        $second = Customer::query()->where('name', 'Új Kft.')->firstOrFail();
        $this->writer()->update($second, $this->attributes(['name' => 'Új Kft.', 'type' => CustomerType::PrivatePerson, 'tax_number' => null]), null);

        $this->assertNull($second->refresh()->tax_number_claim);
        $this->writer()->create($this->attributes(['name' => 'Harmadik Kft.']), null);
        $this->assertSame(3, Customer::query()->count());
    }

    public function test_an_update_that_keeps_the_number_does_not_conflict_with_itself(): void
    {
        $this->tenantInContext();
        $customer = $this->writer()->create($this->attributes(), null);

        $updated = $this->writer()->update($customer, $this->attributes(['name' => 'Cég Zrt.']), null);

        $this->assertSame('Cég Zrt.', $updated->name);
        $this->assertSame(self::TAX_KEY, $updated->refresh()->tax_number_claim);
    }

    public function test_deleting_a_customer_frees_its_number(): void
    {
        $this->tenantInContext();
        $customer = $this->writer()->create($this->attributes(), null);

        $this->app->make(CustomerDeletion::class)->delete($customer, null);

        $this->assertSame(self::TAX_KEY, $this->writer()->create($this->attributes(), null)->tax_number_claim);
    }

    public function test_erasing_a_customer_frees_its_number(): void
    {
        [$tenantId] = $this->tenantInContext();
        $customer = $this->writer()->create($this->attributes(), null);

        $this->app->make(PersonalDataSubjectRights::class)->erase(new PersonalDataSubject('customer', $customer->id, $tenantId));

        $customer->refresh();
        $this->assertNotNull($customer->anonymized_at);
        $this->assertNull($customer->tax_number_key);
        $this->assertNull($customer->tax_number_claim);
        $this->assertSame(self::TAX_KEY, $this->writer()->create($this->attributes(['name' => 'Új tulajdonos']), null)->tax_number_claim);
    }

    public function test_the_database_enforces_the_claim_per_tenant_and_ignores_empty_claims(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);

        $insert = static fn (int $tenantId, ?string $claim): bool => DB::table('customers_customers')->insert([
            'tenant_id' => $tenantId,
            'name' => 'Row',
            'type' => CustomerType::DomesticCompany->value,
            'tax_number_claim' => $claim,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $insert($tenantA, null);
        $insert($tenantA, null);
        $insert($tenantA, 'CLAIM');
        $insert($tenantB, 'CLAIM');

        $this->expectException(UniqueConstraintViolationException::class);
        $insert($tenantA, 'CLAIM');
    }

    public function test_a_claim_left_stale_by_an_older_release_is_released_for_the_next_writer(): void
    {
        [$tenantId] = $this->tenantInContext();
        $changed = $this->createCustomer($tenantId, ['name' => 'Megváltozott', 'type' => CustomerType::DomesticCompany, 'tax_number' => '98765434-1-23', 'tax_number_key' => '98765434123', 'tax_number_claim' => self::TAX_KEY]);

        $created = $this->writer()->create($this->attributes(), null);

        $this->assertSame(self::TAX_KEY, $created->refresh()->tax_number_claim);
        $this->assertNull($changed->refresh()->tax_number_claim);
        $this->assertSame('98765434123', $changed->tax_number_key);
    }

    public function test_a_claim_left_by_an_anonymization_of_an_older_release_is_released(): void
    {
        [$tenantId] = $this->tenantInContext();
        $erased = $this->createCustomer($tenantId, ['name' => '[anonymized #1]', 'tax_number_claim' => self::TAX_KEY]);
        $erased->forceFill(['anonymized_at' => now()])->save();

        $this->assertSame(self::TAX_KEY, $this->writer()->create($this->attributes(), null)->refresh()->tax_number_claim);
    }

    public function test_an_unclaimed_legacy_row_still_blocks_a_new_customer(): void
    {
        [$tenantId] = $this->tenantInContext();
        $this->createCustomer($tenantId, ['name' => 'Régi', 'type' => CustomerType::DomesticCompany, 'tax_number' => self::TAX_NUMBER, 'tax_number_key' => self::TAX_KEY]);

        $this->expectException(TaxNumberAlreadyUsed::class);
        $this->writer()->create($this->attributes(['name' => 'Új']), null);
    }

    public function test_the_writer_validates_the_check_digit_itself(): void
    {
        $this->tenantInContext();

        try {
            $this->writer()->create($this->attributes(['tax_number' => '12345678-2-42']), null);
            $this->fail('The wrong check digit was accepted by the writer.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('tax_number', $exception->errors());
            $this->assertSame(0, Customer::withoutTenantScope()->count());
        }
    }

    public function test_the_form_shows_the_conflict_as_a_field_error(): void
    {
        [, $manager] = $this->tenantInContext();
        $this->writer()->create($this->attributes(), null);

        $this->actingAs($manager)
            ->post(route('customers.store'), $this->payload(['name' => 'Másik']))
            ->assertSessionHasErrors('tax_number');

        $this->assertSame(1, Customer::withoutTenantScope()->count());
    }

    public function test_the_update_endpoint_answers_a_conflict_for_a_taken_number(): void
    {
        [, $manager] = $this->tenantInContext();
        $this->writer()->create($this->attributes(), null);
        $other = $this->writer()->create($this->attributes(['name' => 'Más Kft.', 'tax_number' => '98765434-1-23']), null);

        $this->actingAs($manager)
            ->putJson(route('customers.update', $other), $this->payload(['name' => 'Más Kft.']))
            ->assertConflict()
            ->assertJsonPath('reason', 'duplicate_tax_number');

        $this->assertSame('98765434123', $other->refresh()->tax_number_key);
    }

    public function test_the_claim_backfill_keeps_the_oldest_duplicate_and_leaves_the_rest_unclaimed(): void
    {
        [$tenantId] = $this->tenantInContext();
        $oldest = $this->createCustomer($tenantId, ['name' => 'Legrégebbi', 'tax_number' => self::TAX_NUMBER, 'tax_number_key' => self::TAX_KEY]);
        $newer = $this->createCustomer($tenantId, ['name' => 'Újabb', 'tax_number' => self::TAX_NUMBER, 'tax_number_key' => self::TAX_KEY]);
        $single = $this->createCustomer($tenantId, ['name' => 'Egyedi', 'tax_number' => '98765434-1-23', 'tax_number_key' => '98765434123']);
        $stale = $this->createCustomer($tenantId, ['name' => 'Elavult', 'tax_number' => '10773381-2-44', 'tax_number_key' => '10773381244', 'tax_number_claim' => 'OLD']);
        $emptyKey = $this->createCustomer($tenantId, ['name' => 'Üres', 'tax_number' => '---', 'tax_number_key' => '']);
        $none = $this->createCustomer($tenantId, ['name' => 'Nincs']);

        $this->assertSame(0, Artisan::call('ft:customers:backfill-tax-number-claim'));

        $this->assertSame(self::TAX_KEY, $oldest->refresh()->tax_number_claim);
        $this->assertNull($newer->refresh()->tax_number_claim);
        $this->assertSame('98765434123', $single->refresh()->tax_number_claim);
        $this->assertSame('10773381244', $stale->refresh()->tax_number_claim);
        $this->assertNull($emptyKey->refresh()->tax_number_claim);
        $this->assertNull($none->refresh()->tax_number_claim);

        $this->assertSame(0, Artisan::call('ft:customers:backfill-tax-number-claim'));
        $this->assertSame(self::TAX_KEY, $oldest->refresh()->tax_number_claim);
    }

    public function test_the_claim_backfill_releases_a_stale_claim_whose_number_is_taken(): void
    {
        [$tenantId] = $this->tenantInContext();
        $holder = $this->createCustomer($tenantId, ['name' => 'Tulajdonos', 'tax_number' => self::TAX_NUMBER, 'tax_number_key' => self::TAX_KEY, 'tax_number_claim' => self::TAX_KEY]);
        $stale = $this->createCustomer($tenantId, ['name' => 'Elavult', 'tax_number' => self::TAX_NUMBER, 'tax_number_key' => self::TAX_KEY]);
        DB::table('customers_customers')->where('id', $stale->id)->update(['tax_number_claim' => 'ABANDONED']);

        BackfillCustomerTaxNumberClaim::dispatchForTenants([$tenantId]);

        $this->assertSame(self::TAX_KEY, $holder->refresh()->tax_number_claim);
        $this->assertNull($stale->refresh()->tax_number_claim);
    }

    public function test_the_report_lists_ids_only_and_can_be_limited_to_a_tenant(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $a1 = $this->createCustomer($tenantA, ['name' => 'Titkos Név A1', 'tax_number' => self::TAX_NUMBER, 'tax_number_key' => self::TAX_KEY]);
        $a2 = $this->createCustomer($tenantA, ['name' => 'Titkos Név A2', 'tax_number' => self::TAX_NUMBER, 'tax_number_key' => self::TAX_KEY]);
        $this->createCustomer($tenantB, ['name' => 'Egyedül', 'tax_number' => self::TAX_NUMBER, 'tax_number_key' => self::TAX_KEY]);

        $this->assertSame(0, Artisan::call('ft:customers:report-tax-duplicates'));
        $output = Artisan::output();

        $this->assertStringContainsString($a1->id.', '.$a2->id, $output);
        $this->assertStringNotContainsString(self::TAX_KEY, $output);
        $this->assertStringNotContainsString('Titkos', $output);

        $this->assertSame(0, Artisan::call('ft:customers:report-tax-duplicates', ['--tenant' => (string) $tenantB]));
        $this->assertStringContainsString('No duplicated customer tax numbers.', Artisan::output());
    }

    public function test_the_import_updates_the_taxless_customer_with_the_same_email_instead_of_creating_a_new_one(): void
    {
        [$tenantId, $manager] = $this->tenantInContext();
        $existing = $this->createCustomer($tenantId, ['name' => 'Kovács Kft.', 'type' => CustomerType::DomesticCompany, 'email' => 'iroda@example.hu']);
        $target = $this->app->make(CustomerImportTarget::class);
        $record = new ImportRecord(1, ['name' => 'Kovács Kft.', 'email' => 'iroda@example.hu', 'tax_number' => self::TAX_NUMBER]);

        $plan = $target->plan($record, new ImportContext(1, $manager->id, ImportMode::Plan));
        $this->assertSame(ImportAction::Update, $plan->action);
        $this->assertSame($existing->id, $plan->entityId);
        $this->assertContains('tax_number', $plan->changedFields);

        $result = $target->apply($record, new ImportContext(1, $manager->id, ImportMode::Apply));

        $this->assertSame(ImportOutcome::Updated, $result->outcome);
        $this->assertSame(1, Customer::withoutTenantScope()->count());
        $existing->refresh();
        $this->assertSame(self::TAX_NUMBER, $existing->tax_number);
        $this->assertSame(self::TAX_KEY, $existing->tax_number_claim);

        $again = $target->apply($record, new ImportContext(1, $manager->id, ImportMode::Apply));
        $this->assertSame(ImportOutcome::Unchanged, $again->outcome);
        $this->assertSame(1, Customer::withoutTenantScope()->count());
    }

    public function test_the_import_still_creates_a_customer_when_the_email_belongs_to_a_different_tax_number(): void
    {
        [$tenantId, $manager] = $this->tenantInContext();
        $this->createCustomer($tenantId, ['name' => 'Más Kft.', 'type' => CustomerType::DomesticCompany, 'email' => 'iroda@example.hu', 'tax_number' => '98765434-1-23', 'tax_number_key' => '98765434123']);

        $result = $this->app->make(CustomerImportTarget::class)->apply(
            new ImportRecord(1, ['name' => 'Kovács Kft.', 'email' => 'iroda@example.hu', 'tax_number' => self::TAX_NUMBER]),
            new ImportContext(1, $manager->id, ImportMode::Apply),
        );

        $this->assertSame(ImportOutcome::Created, $result->outcome);
        $this->assertSame(2, Customer::withoutTenantScope()->count());
    }

    public function test_the_import_does_not_guess_between_several_taxless_customers_with_the_same_email(): void
    {
        [$tenantId, $manager] = $this->tenantInContext();
        $this->createCustomer($tenantId, ['name' => 'Egy', 'email' => 'iroda@example.hu']);
        $this->createCustomer($tenantId, ['name' => 'Kettő', 'email' => 'iroda@example.hu']);

        $result = $this->app->make(CustomerImportTarget::class)->apply(
            new ImportRecord(1, ['name' => 'Kovács Kft.', 'email' => 'iroda@example.hu', 'tax_number' => self::TAX_NUMBER, 'type' => 'domestic_company']),
            new ImportContext(1, $manager->id, ImportMode::Apply),
        );

        $this->assertSame(ImportOutcome::Failed, $result->outcome);
        $this->assertSame('ambiguous_match', $result->issues[0]->code);
        $this->assertSame(2, Customer::withoutTenantScope()->count());
    }

    public function test_the_import_rejects_a_wrong_check_digit(): void
    {
        [, $manager] = $this->tenantInContext();

        $result = $this->app->make(CustomerImportTarget::class)->apply(
            new ImportRecord(1, ['name' => 'Hibás Kft.', 'tax_number' => '12345678-2-42']),
            new ImportContext(1, $manager->id, ImportMode::Apply),
        );

        $this->assertSame(ImportOutcome::Failed, $result->outcome);
        $this->assertSame(0, Customer::withoutTenantScope()->count());
    }
}

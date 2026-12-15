<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubjectRights;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Exceptions\CustomerAnonymized;
use FountainTrade\Customers\Exceptions\CustomerChangedMeanwhile;
use FountainTrade\Customers\Import\CustomerImportTarget;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerWriter;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CustomerIntegrityTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Kiss Anna',
            'type' => CustomerType::PrivatePerson->value,
            'email' => 'anna@example.com',
            'country_code' => 'HU',
        ], $overrides);
    }

    private function referenceEveryCustomer(): void
    {
        $this->app->bind('test.reference-everything-guard', static fn (): ImportRevertGuard => new class implements ImportRevertGuard
        {
            public function isReferenced(string $target, int $entityId): bool
            {
                return $target === 'customers';
            }
        });
        $this->app->tag(['test.reference-everything-guard'], ImportRevertGuard::TAG);
    }

    private function erase(int $tenantId, Customer $customer): void
    {
        $this->app->make(PersonalDataSubjectRights::class)
            ->erase(new PersonalDataSubject('customer', $customer->id, $tenantId));
    }

    public function test_a_customer_referenced_by_a_sale_cannot_be_hard_deleted(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Kiss Anna', 'email' => 'anna@example.com']);
        $this->actAsTenant($tenantId);
        $this->referenceEveryCustomer();

        $this->actingAs($manager)
            ->deleteJson(route('customers.destroy', ['customer' => $customer->id]))
            ->assertStatus(409)
            ->assertJsonPath('reason', 'referenced');

        $this->assertDatabaseHas('customers_customers', ['id' => $customer->id, 'email' => 'anna@example.com']);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'customers.customer.deleted')->count());
    }

    public function test_the_form_delete_of_a_referenced_customer_flashes_an_error_and_keeps_the_record(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->actAsTenant($tenantId);
        $this->referenceEveryCustomer();

        $this->actingAs($manager)
            ->delete(route('customers.destroy', ['customer' => $customer->id]))
            ->assertRedirect(route('customers.index'));

        $this->assertDatabaseHas('customers_customers', ['id' => $customer->id]);
    }

    public function test_the_deletion_audit_does_not_carry_the_customer_name(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->deleteJson(route('customers.destroy', ['customer' => $customer->id]))
            ->assertOk();

        $row = DB::table('core_audit_logs')->where('action', 'customers.customer.deleted')->first();

        $this->assertNotNull($row);
        $this->assertStringNotContainsString('Kiss Anna', (string) json_encode($row));
    }

    public function test_an_accent_different_email_does_not_match_an_existing_customer(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $existing = $this->createCustomer($tenantId, ['name' => 'József Első', 'email' => 'józsef@example.hu', 'phone' => '111']);
        $this->actAsTenant($tenantId);

        $target = $this->app->make(CustomerImportTarget::class);
        $record = new ImportRecord(1, ['name' => 'Jozsef Masik', 'email' => 'jozsef@example.hu', 'phone' => '999']);

        $plan = $target->plan($record, new ImportContext(1, $manager->id, ImportMode::Plan));

        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertNull($plan->entityId);

        $target->apply($record, new ImportContext(1, $manager->id, ImportMode::Apply));

        $this->assertSame('111', $existing->refresh()->phone);
        $this->assertSame(2, Customer::query()->count());
    }

    public function test_an_exact_email_still_matches_regardless_of_case(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $existing = $this->createCustomer($tenantId, ['name' => 'József Első', 'email' => 'józsef@example.hu']);
        $this->actAsTenant($tenantId);

        $plan = $this->app->make(CustomerImportTarget::class)->plan(
            new ImportRecord(1, ['name' => 'József Első', 'email' => 'JÓZSEF@Example.hu', 'phone' => '5']),
            new ImportContext(1, $manager->id, ImportMode::Plan),
        );

        $this->assertSame(ImportAction::Update, $plan->action);
        $this->assertSame($existing->id, $plan->entityId);
    }

    public function test_an_accent_different_email_is_not_a_key_conflict_for_a_tax_number_match(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $byTax = $this->createCustomer($tenantId, ['name' => 'Cég Kft.', 'type' => CustomerType::DomesticCompany, 'tax_number' => '12345678-2-42', 'tax_number_key' => '12345678242']);
        $this->createCustomer($tenantId, ['name' => 'Másik', 'email' => 'józsef@example.hu']);
        $this->actAsTenant($tenantId);

        $plan = $this->app->make(CustomerImportTarget::class)->plan(
            new ImportRecord(1, ['name' => 'Cég Kft.', 'tax_number' => '12345678-2-42', 'email' => 'jozsef@example.hu']),
            new ImportContext(1, $manager->id, ImportMode::Plan),
        );

        $this->assertSame(ImportAction::Update, $plan->action);
        $this->assertSame($byTax->id, $plan->entityId);
    }

    public function test_an_erased_customer_is_marked_and_cannot_be_edited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Kiss Anna', 'email' => 'anna@example.com']);
        $this->actAsTenant($tenantId);

        $this->erase($tenantId, $customer);

        $customer->refresh();
        $this->assertNotNull($customer->anonymized_at);
        $this->assertNull($customer->email);

        $this->actingAs($manager)
            ->putJson(route('customers.update', ['customer' => $customer->id]), $this->payload())
            ->assertStatus(409)
            ->assertJsonPath('reason', 'anonymized');

        $customer->refresh();
        $this->assertNull($customer->email);
        $this->assertStringStartsWith('[anonymized', $customer->name);
    }

    public function test_an_anonymized_customer_is_listed_as_such_but_not_offered_to_other_modules(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->actAsTenant($tenantId);

        $this->erase($tenantId, $customer);

        $directory = $this->app->make(CustomerDirectory::class);
        $this->assertNull($directory->find($customer->id));
        $this->assertSame([], $directory->search('anonymized'));

        $this->actingAs($manager)
            ->getJson(route('customers.index'))
            ->assertOk()
            ->assertJsonPath('customers.0.anonymized', true);
    }

    public function test_a_stale_form_version_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->actAsTenant($tenantId);

        $stale = $customer->updated_at?->copy()->subMinute()->toIso8601String();

        $this->actingAs($manager)
            ->putJson(route('customers.update', ['customer' => $customer->id]), $this->payload(['updated_at' => $stale]))
            ->assertStatus(409)
            ->assertJsonPath('reason', 'changed_meanwhile');

        $this->actingAs($manager)
            ->putJson(route('customers.update', ['customer' => $customer->id]), $this->payload(['updated_at' => $customer->updated_at?->toIso8601String()]))
            ->assertOk();
    }

    public function test_the_writer_checks_the_anonymized_flag_on_the_locked_row_not_the_loaded_model(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $loaded = $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->actAsTenant($tenantId);

        DB::table('customers_customers')->where('id', $loaded->id)->update(['anonymized_at' => now()]);

        $this->expectException(CustomerAnonymized::class);

        $this->app->make(CustomerWriter::class)->update($loaded, ['name' => 'Kiss Anna', 'type' => CustomerType::PrivatePerson, 'email' => 'anna@example.com'], null);
    }

    public function test_the_writer_rejects_a_changed_version_on_the_locked_row(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $loaded = $this->createCustomer($tenantId, ['name' => 'Kiss Anna']);
        $this->actAsTenant($tenantId);

        $this->expectException(CustomerChangedMeanwhile::class);

        $this->app->make(CustomerWriter::class)->update(
            $loaded,
            ['name' => 'Kiss Anna', 'type' => CustomerType::PrivatePerson],
            null,
            expectedUpdatedAt: now()->subDay(),
        );
    }
}

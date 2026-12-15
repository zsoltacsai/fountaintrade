<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CustomerAccessAuditTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    public function test_listing_the_customers_records_one_access_entry_without_any_value(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->customer('Zita Zöld', 'zita@example.test');
        $this->customer('Béla Barna', 'bela@example.test');

        $this->actingAs($manager)->getJson(route('customers.index'))->assertOk();

        $row = $this->accessRow('privacy.access.listed');
        $context = $this->context($row);

        $this->assertSame($tenantId, (int) $row['tenant_id']);
        $this->assertSame($manager->id, (int) $row['actor_id']);
        $this->assertSame('customers_customer', $row['subject_type']);
        $this->assertSame(2, $context['count']);
        $this->assertSame('customer_management', $context['purpose']);
        $this->assertFalse($context['filtered']);
        $this->assertSame(['identity', 'contact', 'address', 'tax_id'], $context['fields']);
        $this->assertStringNotContainsString('zita@example.test', (string) $row['context']);
        $this->assertStringNotContainsString('Zita', (string) $row['context']);
    }

    public function test_a_search_is_marked_as_filtered_and_an_empty_result_is_not_recorded(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->customer('Zita Zöld', 'zita@example.test');

        $this->actingAs($manager)->getJson(route('customers.index', ['q' => 'Zita']))->assertOk();
        $this->assertTrue($this->context($this->accessRow('privacy.access.listed'))['filtered']);

        DB::table('core_audit_logs')->delete();

        $this->actingAs($manager)->getJson(route('customers.index', ['q' => 'nobody-matches']))->assertOk();
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'privacy.access.%')->count());
    }

    public function test_a_user_without_the_permission_leaves_no_access_entry(): void
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);
        $this->customer('Zita Zöld', 'zita@example.test');

        $this->actingAs($cashier)->getJson(route('customers.index'))->assertForbidden();

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'privacy.access.%')->count());
    }

    public function test_the_directory_records_a_lookup_and_a_search(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $customer = $this->customer('Zita Zöld', 'zita@example.test');
        $this->actingAs($manager);

        $directory = $this->app->make(CustomerDirectory::class);

        $this->assertNotNull($directory->find($customer->id));
        $this->assertNull($directory->find(999999));
        $this->assertCount(1, $directory->search('Zita'));
        $this->assertSame([], $directory->search('nobody'));

        $viewed = $this->accessRow('privacy.access.viewed');
        $listed = $this->accessRow('privacy.access.listed');

        $this->assertSame((string) $customer->id, $viewed['subject_id']);
        $this->assertSame('customer_lookup', $this->context($viewed)['purpose']);
        $this->assertTrue($this->context($listed)['filtered']);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'privacy.access.viewed')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'privacy.access.listed')->count());
    }

    public function test_the_entry_belongs_to_the_tenant_of_the_actor(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantA);
        $this->customer('Zita Zöld', 'zita@example.test');

        $this->actingAs($managerA)->getJson(route('customers.index'))->assertOk();

        $this->assertSame($tenantA, (int) $this->accessRow('privacy.access.listed')['tenant_id']);
        $this->assertSame(0, DB::table('core_audit_logs')->where('tenant_id', $tenantB)->where('action', 'like', 'privacy.access.%')->count());
        $this->assertNotSame($tenantA, $tenantB);
    }

    private function customer(string $name, string $email): Customer
    {
        return Customer::query()->create([
            'name' => $name,
            'type' => CustomerType::PrivatePerson,
            'email' => $email,
            'active' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function accessRow(string $action): array
    {
        $row = DB::table('core_audit_logs')->where('action', $action)->latest('id')->first();

        $this->assertNotNull($row, "Missing audit entry [{$action}].");

        return (array) $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function context(array $row): array
    {
        $context = json_decode((string) $row['context'], true);

        $this->assertIsArray($context);

        return $context;
    }
}

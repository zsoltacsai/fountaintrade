<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CustomerAuditTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    public function test_creating_updating_and_deleting_a_customer_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->post(route('customers.store'), $this->payload())
            ->assertRedirect(route('customers.index'));

        $customer = Customer::withoutTenantScope()->where('name', 'Audit customer')->firstOrFail();
        $created = $this->auditRow('customers.customer.created');

        $this->assertSame($tenantId, $created['tenant_id']);
        $this->assertSame($manager->id, $created['actor_id']);
        $this->assertSame('customers_customer', $created['subject_type']);
        $this->assertSame((string) $customer->id, $created['subject_id']);

        $createdContext = $this->auditContext('customers.customer.created');

        $this->assertArrayNotHasKey('name', $createdContext);
        $this->assertSame($customer->id, $createdContext['customer_id'] ?? null);
        $this->assertSame(CustomerType::PrivatePerson->value, $createdContext['type'] ?? null);
        $this->assertArrayNotHasKey('email', $createdContext);
        $this->assertArrayNotHasKey('phone', $createdContext);

        $this->actingAs($manager)
            ->put(route('customers.update', ['customer' => $customer->id]), $this->payload([
                'name' => 'Audited rename',
                'type' => CustomerType::DomesticCompany->value,
            ]))
            ->assertRedirect(route('customers.index'));

        $updatedContext = $this->auditContext('customers.customer.updated');

        $this->assertArrayNotHasKey('name', $updatedContext);
        $this->assertSame(CustomerType::DomesticCompany->value, $updatedContext['type'] ?? null);

        $this->actingAs($manager)
            ->delete(route('customers.destroy', ['customer' => $customer->id]))
            ->assertRedirect(route('customers.index'));

        $deleted = $this->auditRow('customers.customer.deleted');

        $this->assertSame($tenantId, $deleted['tenant_id']);
        $this->assertSame($manager->id, $deleted['actor_id']);
        $this->assertSame((string) $customer->id, $deleted['subject_id']);
    }

    /**
     * @return array<string, mixed>
     */
    private function auditRow(string $action): array
    {
        $row = DB::table('core_audit_logs')->where('action', $action)->latest('id')->first();

        $this->assertNotNull($row, "Missing audit entry [{$action}].");

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function auditContext(string $action): array
    {
        $context = json_decode((string) ($this->auditRow($action)['context'] ?? ''), true, 16, JSON_THROW_ON_ERROR);

        $this->assertIsArray($context);

        /** @var array<string, mixed> $context */
        return $context;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Audit customer',
            'type' => CustomerType::PrivatePerson->value,
            'email' => 'audit@example.com',
            'phone' => '+36 30 111 2222',
            'country_code' => 'HU',
            'postal_code' => '1051',
            'city' => 'Budapest',
            'address_line' => 'Fő utca 1.',
            'notes' => null,
            'active' => true,
        ], $overrides);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Customers\Events\CustomerDeleted;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerDeletion;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

final class CustomerDeletionEventTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithCustomerTenants;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');
    }

    protected function tearDown(): void
    {
        $this->truncateDatabaseTables();

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_deleting_a_customer_emits_the_event_and_writes_the_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Deletable customer']);
        $this->actAsTenant($tenantId);

        $deletedIds = [];

        Event::listen(CustomerDeleted::class, static function (CustomerDeleted $event) use (&$deletedIds): void {
            $deletedIds[] = $event->customerId;
        });

        $this->actingAs($manager)
            ->delete(route('customers.destroy', ['customer' => $customer->id]))
            ->assertRedirect(route('customers.index'));

        $this->assertSame([$customer->id], $deletedIds);
        $this->assertNull(Customer::withoutTenantScope()->find($customer->id));

        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'customers.customer.deleted',
            'tenant_id' => $tenantId,
            'subject_type' => 'customers_customer',
            'subject_id' => $customer->id,
            'actor_id' => $manager->id,
        ]);
    }

    public function test_an_outer_transaction_rollback_discards_the_deletion_event_and_audit(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $customer = $this->createCustomer($tenantId, ['name' => 'Rollback customer']);
        $this->actAsTenant($tenantId);

        $deletedIds = [];

        Event::listen(CustomerDeleted::class, static function (CustomerDeleted $event) use (&$deletedIds): void {
            $deletedIds[] = $event->customerId;
        });

        try {
            DB::transaction(function () use ($customer, $manager): void {
                app(CustomerDeletion::class)->delete($customer, $manager->id);

                throw new RuntimeException('outer transaction rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('outer transaction rollback', $exception->getMessage());
        }

        $this->assertSame([], $deletedIds);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'customers.customer.deleted')->count());
        $this->assertDatabaseHas('customers_customers', [
            'id' => $customer->id,
            'tenant_id' => $tenantId,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Pos\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CustomerDeletionReferenceGuardTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create(['name' => 'Guard Store', 'country_code' => 'HU']);
        $this->actAsTenant($this->tenant);
        $this->app->make(Entitlements::class)->enableModuleForTenant($this->tenant->id, 'customers');
    }

    public function test_a_customer_with_a_real_sale_cannot_be_deleted(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Zita Zöld', null);
        $this->sale($customer->id);

        $this->actingAs($owner)
            ->deleteJson(route('customers.destroy', ['customer' => $customer->id]))
            ->assertStatus(409)
            ->assertJsonPath('reason', 'referenced');

        $this->assertDatabaseHas('customers_customers', ['id' => $customer->id]);
    }

    public function test_a_customer_with_a_real_invoice_cannot_be_deleted(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Zita Zöld', '12345678-1-42');
        $this->invoice('12345678-1-42');

        $this->actingAs($owner)
            ->deleteJson(route('customers.destroy', ['customer' => $customer->id]))
            ->assertStatus(409)
            ->assertJsonPath('reason', 'referenced');

        $this->assertDatabaseHas('customers_customers', ['id' => $customer->id]);
    }

    public function test_an_unreferenced_customer_is_still_deleted(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Béla Barna', '87654321-1-42');
        $other = $this->customer('Másik', null);
        $this->sale($other->id);
        $this->invoice('11111111-1-11');

        $this->actingAs($owner)
            ->deleteJson(route('customers.destroy', ['customer' => $customer->id]))
            ->assertOk();

        $this->assertDatabaseMissing('customers_customers', ['id' => $customer->id]);
    }

    public function test_an_invoice_does_not_block_a_customer_without_a_tax_number(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $customer = $this->customer('Béla Barna', null);
        $this->invoice('12345678-1-42');

        $this->actingAs($owner)
            ->deleteJson(route('customers.destroy', ['customer' => $customer->id]))
            ->assertOk();
    }

    private function customer(string $name, ?string $taxNumber): Customer
    {
        return Customer::forTenant($this->tenant->id, fn (): Customer => Customer::query()->create([
            'name' => $name,
            'type' => CustomerType::PrivatePerson,
            'email' => null,
            'tax_number' => $taxNumber,
            'tax_number_key' => $taxNumber === null ? null : str_replace('-', '', $taxNumber),
            'country_code' => 'HU',
            'active' => true,
        ]));
    }

    private function sale(int $customerId): int
    {
        return Sale::forTenant((string) $this->tenant->id, fn (): int => Sale::query()->create([
            'location_id' => 1,
            'customer_id' => $customerId,
            'currency_code' => 'HUF',
            'payment_method' => 'card',
            'net_total' => 1000,
            'vat_total' => 270,
            'gross_total' => 1270,
            'paid_total' => 1270,
            'change_total' => 0,
            'receipt_token' => bin2hex(random_bytes(32)),
            'completed_at' => now(),
        ])->id);
    }

    private function invoice(string $taxNumber): int
    {
        return (int) DB::table('invoicing_invoices')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'status' => 'draft',
            'buyer_name' => 'Buyer',
            'buyer_tax_number' => $taxNumber,
            'buyer_country_code' => 'HU',
            'currency_code' => 'HUF',
            'net_total' => 1000,
            'vat_total' => 270,
            'gross_total' => 1270,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

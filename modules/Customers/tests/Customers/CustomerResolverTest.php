<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Customers\Contracts\CustomerResolver;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Contracts\ExternalCustomer;
use FountainTrade\Customers\Contracts\ExternalCustomerRejected;
use FountainTrade\Customers\Events\CustomerCreated;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Tests\Concerns\InteractsWithCustomerTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class CustomerResolverTest extends TestCase
{
    use InteractsWithCustomerTenants;
    use RefreshDatabase;

    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
    }

    private function resolver(): CustomerResolver
    {
        return $this->app->make(CustomerResolver::class);
    }

    private function buyer(string $name = 'Anna Kovács', ?string $email = 'anna@example.com', ?string $taxNumber = null, string $reference = 'order-1'): ExternalCustomer
    {
        return new ExternalCustomer($name, 'channels', $reference, CustomerType::PrivatePerson, $email, '+36301234567', $taxNumber, 'HU', '1051', 'Budapest', 'Fő utca 1.');
    }

    private function reason(callable $call): string
    {
        try {
            $call();
        } catch (ExternalCustomerRejected $exception) {
            return $exception->reason;
        }

        $this->fail('The customer was not rejected.');
    }

    public function test_an_unknown_buyer_is_created_with_the_source_marker(): void
    {
        Event::fake([CustomerCreated::class]);

        $resolution = $this->resolver()->findOrCreate($this->buyer());

        $this->assertTrue($resolution->created);
        $this->assertSame($this->tenantId, $resolution->customer->tenantId);
        $this->assertSame('Anna Kovács', $resolution->customer->name);
        $this->assertSame('anna@example.com', $resolution->customer->email);
        $row = Customer::query()->findOrFail($resolution->customer->id);
        $this->assertSame('channels', $row->source);
        $this->assertSame('order-1', $row->source_reference);
        Event::assertDispatched(CustomerCreated::class);
    }

    public function test_the_same_email_in_any_case_finds_the_customer_instead_of_creating_a_copy(): void
    {
        $first = $this->resolver()->findOrCreate($this->buyer());
        $second = $this->resolver()->findOrCreate($this->buyer(name: 'A. Kovács', email: 'ANNA@Example.com', reference: 'order-2'));

        $this->assertFalse($second->created);
        $this->assertSame($first->customer->id, $second->customer->id);
        $this->assertSame(1, Customer::query()->count());
        $this->assertSame('order-1', Customer::query()->firstOrFail()->source_reference);
    }

    public function test_the_tax_number_finds_the_customer_before_the_email(): void
    {
        $existing = $this->createCustomer($this->tenantId, ['name' => 'Példa Kft.', 'type' => CustomerType::DomesticCompany, 'tax_number' => '12345676-1-23', 'tax_number_key' => '12345676123', 'email' => 'office@example.com']);

        $resolution = $this->resolver()->findOrCreate($this->buyer(name: 'Példa', email: 'other@example.com', taxNumber: '12345676-1-23'));

        $this->assertFalse($resolution->created);
        $this->assertSame($existing->id, $resolution->customer->id);
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_two_customers_with_the_same_email_are_ambiguous_and_nothing_is_guessed(): void
    {
        $this->createCustomer($this->tenantId, ['name' => 'One', 'email' => 'dup@example.com']);
        $this->createCustomer($this->tenantId, ['name' => 'Two', 'email' => 'dup@example.com']);

        $this->assertSame('ambiguous_customer', $this->reason(fn () => $this->resolver()->findOrCreate($this->buyer(email: 'dup@example.com'))));
        $this->assertSame(2, Customer::query()->count());
    }

    public function test_an_anonymized_customer_is_never_matched(): void
    {
        $gone = $this->createCustomer($this->tenantId, ['name' => '[anonymized #1]', 'email' => 'anna@example.com']);
        $gone->forceFill(['anonymized_at' => now()])->save();

        $resolution = $this->resolver()->findOrCreate($this->buyer());

        $this->assertTrue($resolution->created);
        $this->assertNotSame($gone->id, $resolution->customer->id);
    }

    public function test_a_customer_of_another_tenant_is_not_matched_and_the_new_one_belongs_to_the_current_tenant(): void
    {
        [$other] = $this->tenantWithMember(SystemRole::Manager);
        $foreign = $this->createCustomer($other, ['name' => 'Foreign', 'email' => 'anna@example.com']);

        $resolution = $this->resolver()->findOrCreate($this->buyer());

        $this->assertTrue($resolution->created);
        $this->assertNotSame($foreign->id, $resolution->customer->id);
        $this->assertSame($this->tenantId, $resolution->customer->tenantId);
        $this->assertSame(1, Customer::withoutTenantScope()->where('tenant_id', $other)->count());
    }

    public function test_invalid_input_is_rejected_and_nothing_is_created(): void
    {
        $this->assertSame('invalid_name', $this->reason(fn () => $this->resolver()->findOrCreate($this->buyer(name: '  '))));
        $this->assertSame('invalid_email', $this->reason(fn () => $this->resolver()->findOrCreate($this->buyer(email: 'not-an-email'))));
        $this->assertSame('invalid_source', $this->reason(fn () => $this->resolver()->findOrCreate(new ExternalCustomer('Anna', ''))));
        $this->assertSame('invalid_tax_number', $this->reason(fn () => $this->resolver()->findOrCreate(new ExternalCustomer('Cég', 'channels', null, CustomerType::DomesticCompany, null, null, '123', 'HU'))));
        $this->assertSame(0, Customer::query()->count());
    }

    public function test_the_resolver_lock_is_released_after_every_call_even_when_it_fails(): void
    {
        $this->resolver()->findOrCreate($this->buyer());
        $this->reason(fn () => $this->resolver()->findOrCreate($this->buyer(name: '  ')));
        $name = 'ft-customer-resolve:'.$this->tenantId.':'.sha1('anna@example.com');

        $this->assertSame(1, (int) DB::selectOne('SELECT IS_FREE_LOCK(?) AS free', [$name])->free);
    }

    public function test_the_module_entitlement_is_required(): void
    {
        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'customers');

        $this->assertSame('module_not_entitled', $this->reason(fn () => $this->resolver()->findOrCreate($this->buyer())));
        $this->assertSame(0, Customer::query()->count());
    }

    public function test_a_missing_tenant_context_is_refused(): void
    {
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);
        $this->resolver()->findOrCreate($this->buyer());
    }
}

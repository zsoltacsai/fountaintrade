<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Sales;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CustomerLookupTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_a_guest_cannot_search_customers(): void
    {
        $this->getJson(route('pos.customers.search', ['q' => 'Kiss']))->assertUnauthorized();
    }

    public function test_a_user_without_the_sell_permission_is_refused(): void
    {
        [$tenantId] = $this->till();
        $accountant = $this->addTenantMember($tenantId, SystemRole::Accountant);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)->getJson(route('pos.customers.search', ['q' => 'Kiss']))->assertForbidden();
    }

    public function test_a_tenant_without_the_pos_entitlement_is_refused(): void
    {
        [, $cashier] = $this->till(plan: null);

        $this->actingAs($cashier)->getJson(route('pos.customers.search', ['q' => 'Kiss']))->assertForbidden();
    }

    public function test_the_term_is_required_and_has_a_minimum_length(): void
    {
        [, $cashier] = $this->till();

        $this->actingAs($cashier)->getJson(route('pos.customers.search'))->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->actingAs($cashier)->getJson(route('pos.customers.search', ['q' => 'K']))->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->actingAs($cashier)->getJson(route('pos.customers.search', ['q' => str_repeat('a', 101)]))->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_it_finds_customers_by_name_email_and_tax_number(): void
    {
        [$tenantId, $cashier] = $this->till();
        $this->customer($tenantId, 'Kiss Béla', 'bela@example.test', '12345678-2-42', '12345678242');
        $this->customer($tenantId, 'Nagy Anna', 'anna@example.test', null, null);

        $this->assertSame(['Kiss Béla'], $this->names($cashier, 'Kiss'));
        $this->assertSame(['Nagy Anna'], $this->names($cashier, 'anna@example'));
        $this->assertSame(['Kiss Béla'], $this->names($cashier, '12345678-2'));
        $this->assertSame(['Kiss Béla'], $this->names($cashier, '1234567824'));
        $this->assertSame([], $this->names($cashier, 'Nincs ilyen'));
    }

    public function test_the_response_carries_only_the_fields_the_till_needs(): void
    {
        [$tenantId, $cashier] = $this->till();
        $this->customer($tenantId, 'Kiss Béla', 'bela@example.test', '12345678-2-42', '12345678242');

        $this->actingAs($cashier)
            ->getJson(route('pos.customers.search', ['q' => 'Kiss']))
            ->assertOk()
            ->assertJsonCount(1, 'customers')
            ->assertJsonPath('customers.0.name', 'Kiss Béla')
            ->assertJsonPath('customers.0.email', 'bela@example.test')
            ->assertJsonPath('customers.0.tax_number', '12345678-2-42')
            ->assertJsonMissingPath('customers.0.phone')
            ->assertJsonMissingPath('customers.0.address_line');
    }

    public function test_the_result_count_is_limited(): void
    {
        [$tenantId, $cashier] = $this->till();

        for ($index = 1; $index <= 12; $index++) {
            $this->customer($tenantId, sprintf('Teszt vevő %02d', $index), null, null, null);
        }

        $this->actingAs($cashier)
            ->getJson(route('pos.customers.search', ['q' => 'Teszt']))
            ->assertOk()
            ->assertJsonCount(8, 'customers')
            ->assertJsonPath('customers.0.name', 'Teszt vevő 01');
    }

    public function test_other_tenants_customers_never_appear(): void
    {
        [$tenantId, $cashier] = $this->till();
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->customer($tenantId, 'Saját Kft.', null, null, null);
        $this->customer($otherTenantId, 'Saját Idegen Kft.', null, '99999999-2-42', '99999999242');
        $this->actAsTenant($tenantId);

        $this->assertSame(['Saját Kft.'], $this->names($cashier, 'Saját'));
        $this->assertSame([], $this->names($cashier, '99999999'));
    }

    public function test_anonymized_customers_are_not_offered(): void
    {
        [$tenantId, $cashier] = $this->till();
        $this->customer($tenantId, 'Törölt Vevő', null, null, null, anonymized: true);

        $this->assertSame([], $this->names($cashier, 'Törölt'));
    }

    /**
     * @return list<string>
     */
    private function names(User $user, string $term): array
    {
        $response = $this->actingAs($user)->getJson(route('pos.customers.search', ['q' => $term]))->assertOk();

        return array_values(array_map(static fn (array $customer): string => $customer['name'], $response->json('customers')));
    }

    /**
     * @return array{0: int, 1: User}
     */
    private function till(?PlanSlug $plan = PlanSlug::Premium): array
    {
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);

        if ($plan !== null) {
            $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, $plan);
        } else {
            DB::table('core_tenant_entitlements')->where('tenant_id', $tenantId)->delete();
            $this->app->make(Entitlements::class)->forget($tenantId);
        }

        $this->actAsTenant($tenantId);

        return [$tenantId, $cashier];
    }

    private function customer(int $tenantId, string $name, ?string $email, ?string $taxNumber, ?string $taxKey, bool $anonymized = false): void
    {
        DB::table('customers_customers')->insert([
            'tenant_id' => $tenantId,
            'name' => $name,
            'type' => 'private_person',
            'email' => $email,
            'tax_number' => $taxNumber,
            'tax_number_key' => $taxKey,
            'country_code' => 'HU',
            'active' => true,
            'anonymized_at' => $anonymized ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

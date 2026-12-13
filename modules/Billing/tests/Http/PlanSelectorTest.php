<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Http;

use FountainTrade\Billing\Models\Price;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class PlanSelectorTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    public function test_the_pages_are_a_404_while_the_flag_is_off(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->get('/app/billing/plans')->assertNotFound();
        $this->actingAs($owner)->postJson('/app/billing/quote', ['plan' => 'starter', 'cycle' => 'monthly'])->assertNotFound();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPrices();
    }

    public function test_a_cashier_cannot_use_the_plan_selector(): void
    {
        $this->enableBilling();
        [$tenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->get('/app/billing/plans')->assertForbidden();
        $this->actingAs($cashier)->postJson('/app/billing/quote', ['plan' => 'starter', 'cycle' => 'monthly'])->assertForbidden();
    }

    public function test_the_page_lists_the_public_plans_in_the_workspace_currency(): void
    {
        $this->enableBilling();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->get('/app/billing/plans')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('billing/Plans')
                ->where('available', true)
                ->where('currency', 'HUF')
                ->has('plans', 3)
                ->where('plans.0.slug', 'starter')
                ->where('plans.0.monthly.amount', 5990)
                ->where('plans.0.yearly.amount', 59900)
                ->missing('addons'));
    }

    public function test_a_workspace_with_an_unpriced_currency_gets_euro_prices(): void
    {
        $this->enableBilling();
        [$tenantId, $owner] = $this->tenantWithMember(SystemRole::Owner, 'Polish Store', 'PLN');
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->get('/app/billing/plans')
            ->assertInertia(fn (Assert $page): Assert => $page->where('currency', 'EUR'));
    }

    public function test_the_page_reports_an_unavailable_price_list(): void
    {
        $this->enableBilling();
        Price::query()->update(['status' => Price::STATUS_RETIRED]);
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->get('/app/billing/plans')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('available', false)->where('plans', []));

        $this->actingAs($owner)
            ->postJson('/app/billing/quote', ['plan' => 'starter', 'cycle' => 'monthly'])
            ->assertUnprocessable();
    }

    public function test_the_total_is_calculated_on_the_server_and_ignores_client_amounts(): void
    {
        $this->enableBilling();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->postJson('/app/billing/quote', [
                'plan' => 'business',
                'addons' => ['marketplace', 'ai'],
                'cycle' => 'monthly',
                'currency' => 'USD',
                'total' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('currency', 'HUF')
            ->assertJsonPath('total.amount', 14990)
            ->assertJsonPath('discount.amount', 0)
            ->assertJsonCount(3, 'lines');

        $this->actingAs($owner)
            ->postJson('/app/billing/quote', ['plan' => 'business', 'cycle' => 'yearly'])
            ->assertOk()
            ->assertJsonPath('total.amount', 129900);
    }

    public function test_an_unselectable_plan_an_unknown_addon_and_a_bad_cycle_are_rejected(): void
    {
        $this->enableBilling();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->postJson('/app/billing/quote', ['plan' => 'friend', 'cycle' => 'monthly'])->assertUnprocessable();
        $this->actingAs($owner)->postJson('/app/billing/quote', ['plan' => 'starter', 'addons' => ['nope'], 'cycle' => 'monthly'])->assertUnprocessable();
        $this->actingAs($owner)->postJson('/app/billing/quote', ['plan' => 'starter', 'cycle' => 'weekly'])->assertUnprocessable()->assertJsonValidationErrors('cycle');
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Http;

use App\Models\User;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Billing\Prices\PriceMatrix;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class AdminPricesTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableBilling();
        $this->seedPrices();
        $this->admin = $this->platformAdmin();
    }

    /**
     * @return array<string, array<string, array<string, string>>>
     */
    private function currentMatrix(): array
    {
        return $this->app->make(PriceMatrix::class)->activeMajorAmounts();
    }

    public function test_the_page_is_a_404_while_the_flag_is_off(): void
    {
        $this->disableFeature('billing.subscriptions');

        $this->actingAs($this->admin)->get('/admin/billing/prices')->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/billing/prices', [])->assertNotFound();
    }

    public function test_only_a_platform_admin_with_two_factor_reaches_the_price_pages(): void
    {
        $plain = User::factory()->create();
        $this->actingAs($plain)->get('/admin/billing/prices')->assertForbidden();
        $this->actingAs($plain)->post('/admin/billing/prices', [])->assertForbidden();
        $this->admin->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        $this->actingAs($this->admin)->get('/admin/billing/prices')->assertRedirect();
        $this->actingAs($this->admin)->post('/admin/billing/prices', [])->assertRedirect();
        $this->assertSame(1, (int) Price::query()->max('price_version'));
    }

    public function test_the_index_lists_the_versions_and_the_active_prices(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/billing/prices')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('admin/billing/Prices')
                ->where('active_version', 1)
                ->where('versions.0.version', 1)
                ->where('versions.0.status', 'active')
                ->where('versions.0.rows', 104)
                ->has('items', 13)
                ->where('currencies', ['EUR', 'GBP', 'HUF', 'USD'])
                ->where('active_prices.plan:starter.HUF.monthly', '5990')
                ->where('active_prices.plan:starter.EUR.yearly', '169.00'));
    }

    public function test_a_valid_draft_is_stored_audited_and_does_not_change_the_live_prices(): void
    {
        $matrix = $this->currentMatrix();
        $matrix['plan:starter']['HUF']['monthly'] = '4990';
        $matrix['plan:starter']['HUF']['yearly'] = '49900';

        $this->actingAs($this->admin)
            ->post('/admin/billing/prices', ['reason' => 'Autumn price review', 'prices' => $matrix])
            ->assertRedirect()
            ->assertSessionHas('status', 'billing-price-version-created');

        $this->assertSame(104, Price::query()->where('price_version', 2)->where('status', Price::STATUS_DRAFT)->count());
        $this->assertSame(4990, (int) Price::query()->where('price_version', 2)->where('item_slug', 'starter')->where('currency', 'HUF')->where('cycle', 'monthly')->value('amount_minor'));
        $this->assertSame(5990, $this->app->make(PublicPriceCatalog::class)->quote('starter', [], 'HUF', BillingCycle::Monthly)->total->minorAmount());
        $this->assertSame(1, $this->app->make(PublicPriceCatalog::class)->quote('starter', [], 'HUF', BillingCycle::Monthly)->priceVersion);

        $audit = DB::table('core_audit_logs')->where('action', 'billing.price_version.created')->sole();
        $this->assertNull($audit->tenant_id);
        $this->assertSame($this->admin->id, (int) $audit->actor_id);
        $context = json_decode((string) $audit->context, true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame(2, $context['price_version']);
        $this->assertSame('Autumn price review', $context['reason']);
    }

    public function test_an_ending_that_breaks_the_pricing_rule_is_rejected(): void
    {
        $matrix = $this->currentMatrix();
        $matrix['plan:starter']['HUF']['monthly'] = '4000';
        $matrix['plan:business']['EUR']['monthly'] = '20.00';
        $matrix['addon:ai']['EUR']['monthly'] = '3.50';

        $this->actingAs($this->admin)
            ->postJson('/admin/billing/prices', ['reason' => 'Bad endings', 'prices' => $matrix])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'prices.plan:starter.HUF.monthly',
                'prices.plan:business.EUR.monthly',
                'prices.addon:ai.EUR.monthly',
            ]);

        $this->assertSame(1, (int) Price::query()->max('price_version'));
    }

    public function test_an_incomplete_or_malformed_matrix_and_a_missing_reason_are_rejected(): void
    {
        $matrix = $this->currentMatrix();
        unset($matrix['plan:premium']['USD']);
        $matrix['plan:starter']['EUR']['monthly'] = 'ten';
        $matrix['plan:business']['HUF']['monthly'] = '12990.123';

        $this->actingAs($this->admin)
            ->postJson('/admin/billing/prices', ['prices' => $matrix])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->actingAs($this->admin)
            ->postJson('/admin/billing/prices', ['reason' => 'Incomplete', 'prices' => $matrix])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'prices.plan:premium.USD.monthly',
                'prices.plan:premium.USD.yearly',
                'prices.plan:starter.EUR.monthly',
                'prices.plan:business.HUF.monthly',
            ]);

        $this->assertSame(1, (int) Price::query()->max('price_version'));
    }
}

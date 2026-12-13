<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Contracts\PublicPriceCatalog;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Billing\Prices\InitialPriceSeeder;
use FountainTrade\Billing\Prices\PriceListPolicy;
use FountainTrade\Billing\Tests\Concerns\InteractsWithBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class PriceListTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPrices();
    }

    private function catalog(): PublicPriceCatalog
    {
        return $this->app->make(PublicPriceCatalog::class);
    }

    public function test_the_first_version_is_seeded_from_the_plan_catalog_and_is_idempotent(): void
    {
        $count = Price::query()->count();

        $this->assertSame(1, (int) Price::query()->where('status', Price::STATUS_ACTIVE)->max('price_version'));

        $this->assertSame(0, $this->app->make(InitialPriceSeeder::class)->seed());
        $this->assertSame(0, Artisan::call('ft:billing:prices:seed'));
        $this->assertSame($count, Price::query()->count());
        $this->assertSame(104, $count);
    }

    public function test_a_changed_plan_catalog_creates_one_inactive_draft_version_and_leaves_the_active_rows_alone(): void
    {
        $seeder = $this->app->make(InitialPriceSeeder::class);
        $this->assertNull($seeder->seedDraftVersionForChangedPrices());

        Price::query()->where('item_slug', 'business')->where('currency', 'HUF')->where('cycle', 'monthly')->update(['amount_minor' => 7990]);

        $this->assertSame(2, $seeder->seedDraftVersionForChangedPrices());
        $this->assertNull($seeder->seedDraftVersionForChangedPrices());
        $this->assertSame(104, Price::query()->where('price_version', 2)->where('status', Price::STATUS_DRAFT)->count());
        $this->assertSame(1, (int) Price::query()->where('status', Price::STATUS_ACTIVE)->max('price_version'));
        $this->assertSame(7990, (int) Price::query()->where('price_version', 1)->where('item_slug', 'business')->where('currency', 'HUF')->where('cycle', 'monthly')->value('amount_minor'));
        $this->assertSame(12990, (int) Price::query()->where('price_version', 2)->where('item_slug', 'business')->where('currency', 'HUF')->where('cycle', 'monthly')->value('amount_minor'));
    }

    public function test_the_yearly_price_is_ten_times_the_monthly_price(): void
    {
        $monthly = Price::query()->where('cycle', 'monthly')->get();

        foreach ($monthly as $price) {
            $yearly = Price::query()
                ->where('cycle', 'yearly')
                ->where('item_type', $price->item_type)
                ->where('item_slug', $price->item_slug)
                ->where('currency', $price->currency)
                ->where('price_version', 1)
                ->sole();

            $this->assertSame($price->amount_minor * 10, $yearly->amount_minor);
        }
    }

    public function test_the_seeded_prices_follow_the_ending_rules(): void
    {
        $policy = new PriceListPolicy;

        foreach (Price::query()->get() as $price) {
            $this->assertTrue(
                $policy->endingIsValid($price->item_type, BillingCycle::from($price->cycle), $price->currency, $price->amount_minor),
                sprintf('%s %s %s %s = %d', $price->item_type, $price->item_slug, $price->currency, $price->cycle, $price->amount_minor),
            );
        }
    }

    public function test_the_public_catalog_lists_only_public_plans_with_both_cycles(): void
    {
        $plans = $this->catalog()->plans('EUR');

        $this->assertSame(['starter', 'business', 'premium'], array_map(static fn ($plan): string => $plan->slug, $plans));
        $this->assertSame(1690, $plans[0]->monthly->minorAmount());
        $this->assertSame(16900, $plans[0]->yearly->minorAmount());

        $addons = $this->catalog()->addons('HUF');

        $this->assertSame(['ai', 'ai-pack', 'extra-channel', 'extra-location', 'extra-user', 'manufacturing', 'marketplace'], array_map(static fn ($addon): string => $addon->slug, $addons));
        $this->assertSame(1000, $addons[0]->monthly->minorAmount());
    }

    public function test_the_plan_examples_come_out_of_the_seeded_price_list(): void
    {
        $examples = [
            ['business', ['marketplace', 'ai'], 'HUF', 14990],
            ['business', ['marketplace'], 'EUR', 3790],
            ['business', ['manufacturing'], 'HUF', 19980],
            ['premium', ['marketplace', 'ai'], 'HUF', 26990],
        ];

        foreach ($examples as [$plan, $addons, $currency, $total]) {
            $this->assertSame($total, $this->catalog()->quote($plan, $addons, $currency, BillingCycle::Monthly)->total->minorAmount());
        }
    }

    public function test_the_addon_list_for_a_plan_holds_only_the_addons_it_may_use_and_the_full_list_is_marked(): void
    {
        $starter = array_map(static fn ($addon): string => $addon->slug, $this->catalog()->addons('HUF', 'starter'));
        $this->assertSame(['extra-location'], $starter);

        $business = array_map(static fn ($addon): string => $addon->slug, $this->catalog()->addons('HUF', 'business'));
        $this->assertContains('extra-user', $business);
        $this->assertContains('ai-pack', $business);
        $this->assertContains('manufacturing', $business);

        $premium = array_map(static fn ($addon): string => $addon->slug, $this->catalog()->addons('HUF', 'premium'));
        $this->assertNotContains('manufacturing', $premium);

        $all = [];

        foreach ($this->catalog()->addons('HUF') as $addon) {
            $all[$addon->slug] = $addon->eligiblePlans;
        }

        $this->assertSame(['business'], $all['manufacturing']);
        $this->assertSame(['starter', 'business', 'premium'], $all['extra-location']);
    }

    public function test_ineligible_addons_cannot_be_quoted_and_eligible_extras_are_added_to_the_total(): void
    {
        $this->assertSame(15480, $this->catalog()->quote('business', ['extra-user'], 'HUF', BillingCycle::Monthly)->total->minorAmount());
        $this->assertSame(5990 + 2990, $this->catalog()->quote('starter', ['extra-location'], 'HUF', BillingCycle::Monthly)->total->minorAmount());

        foreach (['extra-user', 'extra-channel', 'ai-pack', 'ai', 'manufacturing'] as $addon) {
            try {
                $this->catalog()->quote('starter', [$addon], 'HUF', BillingCycle::Monthly);
                $this->fail($addon.' must not be quotable for Starter.');
            } catch (PriceNotAvailable) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_hidden_friend_plan_and_unknown_addons_cannot_be_quoted(): void
    {
        try {
            $this->catalog()->quote('friend', [], 'HUF', BillingCycle::Monthly);
            $this->fail('The friend plan is not selectable.');
        } catch (PriceNotAvailable) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(PriceNotAvailable::class);

        $this->catalog()->quote('starter', ['nope'], 'HUF', BillingCycle::Monthly);
    }

    public function test_the_currency_falls_back_to_euro_when_the_list_has_no_price_in_it(): void
    {
        $this->assertSame('HUF', $this->catalog()->currencyFor('huf'));
        $this->assertSame('EUR', $this->catalog()->currencyFor('PLN'));
        $this->assertSame('EUR', $this->catalog()->currencyFor(null));
    }

    public function test_without_an_active_version_the_catalog_reports_unavailable(): void
    {
        Price::query()->update(['status' => Price::STATUS_RETIRED]);

        $this->expectException(PriceNotAvailable::class);

        $this->catalog()->plans('HUF');
    }
}

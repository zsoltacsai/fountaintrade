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
        $this->assertSame(6 * 4 * 2, $count);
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

        $this->assertSame(['start', 'business', 'premium'], array_map(static fn ($plan): string => $plan->slug, $plans));
        $this->assertSame(1090, $plans[0]->monthly->minorAmount());
        $this->assertSame(10900, $plans[0]->yearly->minorAmount());

        $addons = $this->catalog()->addons('HUF');

        $this->assertSame(['ai', 'marketplace'], array_map(static fn ($addon): string => $addon->slug, $addons));
        $this->assertSame(1000, $addons[0]->monthly->minorAmount());
    }

    public function test_the_plan_examples_come_out_of_the_seeded_price_list(): void
    {
        $examples = [
            ['start', ['marketplace', 'ai'], 'HUF', 5990],
            ['start', ['marketplace', 'ai'], 'EUR', 1690],
            ['business', ['marketplace'], 'EUR', 2290],
            ['premium', ['marketplace', 'ai'], 'HUF', 16990],
        ];

        foreach ($examples as [$plan, $addons, $currency, $total]) {
            $this->assertSame($total, $this->catalog()->quote($plan, $addons, $currency, BillingCycle::Monthly)->total->minorAmount());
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

        $this->catalog()->quote('start', ['nope'], 'HUF', BillingCycle::Monthly);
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

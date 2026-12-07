<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Contracts\PriceNotAvailable;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Billing\Prices\PriceBook;
use FountainTrade\Billing\Prices\PriceCalculator;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceCalculatorTest extends TestCase
{
    private const array MONTHLY = [
        'start' => ['HUF' => 3990, 'EUR' => 1090],
        'business' => ['HUF' => 7990, 'EUR' => 1990],
        'premium' => ['HUF' => 14990, 'EUR' => 3990],
        'friend' => ['HUF' => 0, 'EUR' => 0],
    ];

    private function book(): PriceBook
    {
        $amounts = [];

        foreach (self::MONTHLY as $slug => $currencies) {
            foreach ($currencies as $currency => $minor) {
                $amounts[PriceBook::key(Price::TYPE_PLAN, $slug, $currency, BillingCycle::Monthly)] = $minor;
                $amounts[PriceBook::key(Price::TYPE_PLAN, $slug, $currency, BillingCycle::Yearly)] = $minor * 10;
            }
        }

        foreach (['marketplace', 'ai'] as $slug) {
            $amounts[PriceBook::key(Price::TYPE_ADDON, $slug, 'HUF', BillingCycle::Monthly)] = 1000;
            $amounts[PriceBook::key(Price::TYPE_ADDON, $slug, 'HUF', BillingCycle::Yearly)] = 10000;
            $amounts[PriceBook::key(Price::TYPE_ADDON, $slug, 'EUR', BillingCycle::Monthly)] = 300;
            $amounts[PriceBook::key(Price::TYPE_ADDON, $slug, 'EUR', BillingCycle::Yearly)] = 3000;
        }

        return new PriceBook(1, $amounts);
    }

    /**
     * @param  list<string>  $included
     */
    private function plan(string $slug, array $included = []): PlanData
    {
        return new PlanData(1, $slug, $slug, $slug, '', '', true, 1, [], [], [], [], $included);
    }

    /**
     * @return iterable<string, array{string, list<string>, string, int}>
     */
    public static function examples(): iterable
    {
        foreach ([
            ['start', [], 'HUF', 3990], ['start', ['marketplace'], 'HUF', 4990], ['start', ['ai', 'marketplace'], 'HUF', 5990],
            ['business', [], 'HUF', 7990], ['business', ['marketplace'], 'HUF', 8990], ['business', ['marketplace', 'ai'], 'HUF', 9990],
            ['premium', [], 'HUF', 14990], ['premium', ['marketplace'], 'HUF', 15990], ['premium', ['marketplace', 'ai'], 'HUF', 16990],
            ['start', [], 'EUR', 1090], ['start', ['marketplace'], 'EUR', 1390], ['start', ['marketplace', 'ai'], 'EUR', 1690],
            ['business', [], 'EUR', 1990], ['business', ['marketplace'], 'EUR', 2290], ['business', ['marketplace', 'ai'], 'EUR', 2590],
            ['premium', [], 'EUR', 3990], ['premium', ['marketplace'], 'EUR', 4290], ['premium', ['marketplace', 'ai'], 'EUR', 4590],
        ] as [$plan, $addons, $currency, $total]) {
            yield sprintf('%s + %s in %s', $plan, implode('+', $addons) ?: 'nothing', $currency) => [$plan, $addons, $currency, $total];
        }
    }

    /**
     * @param  list<string>  $addons
     */
    #[DataProvider('examples')]
    public function test_the_monthly_total_matches_the_plan_examples(string $plan, array $addons, string $currency, int $total): void
    {
        $quote = (new PriceCalculator)->quote($this->book(), $this->plan($plan), $addons, $currency, BillingCycle::Monthly);

        $this->assertSame($total, $quote->total->minorAmount());
        $this->assertSame($currency, $quote->total->currencyCode());
        $this->assertTrue($quote->discount->isZero());
        $this->assertSame(1, $quote->priceVersion);
    }

    public function test_the_yearly_price_is_explicit_and_ten_months_of_the_monthly_price(): void
    {
        $quote = (new PriceCalculator)->quote($this->book(), $this->plan('start'), ['marketplace', 'ai'], 'EUR', BillingCycle::Yearly);

        $this->assertSame(16900, $quote->total->minorAmount());
        $this->assertCount(3, $quote->lines);
    }

    public function test_included_addons_are_free_and_duplicates_count_once(): void
    {
        $quote = (new PriceCalculator)->quote($this->book(), $this->plan('friend', ['marketplace', 'ai']), ['ai', 'marketplace', 'ai'], 'HUF', BillingCycle::Monthly);

        $this->assertTrue($quote->total->isZero());
        $this->assertCount(3, $quote->lines);
        $this->assertTrue($quote->lines[1]->included);
        $this->assertSame(['plan', 'addon', 'addon'], array_map(static fn ($line): string => $line->itemType, $quote->lines));
    }

    public function test_a_missing_price_is_an_error_not_a_zero(): void
    {
        $this->expectException(PriceNotAvailable::class);

        (new PriceCalculator)->quote($this->book(), $this->plan('start'), [], 'USD', BillingCycle::Monthly);
    }

    public function test_the_currency_is_case_insensitive(): void
    {
        $quote = (new PriceCalculator)->quote($this->book(), $this->plan('start'), [], 'eur', BillingCycle::Monthly);

        $this->assertTrue($quote->total->equals(Money::ofMinor(1090, 'EUR')));
    }
}

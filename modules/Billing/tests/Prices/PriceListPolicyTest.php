<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Billing\Prices\PriceListPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceListPolicyTest extends TestCase
{
    /**
     * @return iterable<string, array{string, BillingCycle, string, int, bool}>
     */
    public static function endings(): iterable
    {
        yield 'forint plan ends in 990' => [Price::TYPE_PLAN, BillingCycle::Monthly, 'HUF', 3990, true];
        yield 'forint plan not 990' => [Price::TYPE_PLAN, BillingCycle::Monthly, 'HUF', 4000, false];
        yield 'euro plan ends in .90' => [Price::TYPE_PLAN, BillingCycle::Monthly, 'EUR', 1090, true];
        yield 'euro plan not .90' => [Price::TYPE_PLAN, BillingCycle::Monthly, 'EUR', 1099, false];
        yield 'pound plan ends in .90' => [Price::TYPE_PLAN, BillingCycle::Monthly, 'GBP', 3490, true];
        yield 'dollar plan not .90' => [Price::TYPE_PLAN, BillingCycle::Monthly, 'USD', 4200, false];
        yield 'free plan is allowed' => [Price::TYPE_PLAN, BillingCycle::Monthly, 'EUR', 0, true];
        yield 'yearly euro plan is round' => [Price::TYPE_PLAN, BillingCycle::Yearly, 'EUR', 10900, true];
        yield 'yearly euro plan with cents' => [Price::TYPE_PLAN, BillingCycle::Yearly, 'EUR', 10990, false];
        yield 'addon whole euro' => [Price::TYPE_ADDON, BillingCycle::Monthly, 'EUR', 300, true];
        yield 'addon with cents' => [Price::TYPE_ADDON, BillingCycle::Monthly, 'EUR', 350, false];
        yield 'addon forint' => [Price::TYPE_ADDON, BillingCycle::Monthly, 'HUF', 1000, true];
    }

    #[DataProvider('endings')]
    public function test_the_ending_rules(string $type, BillingCycle $cycle, string $currency, int $minor, bool $valid): void
    {
        $this->assertSame($valid, (new PriceListPolicy)->endingIsValid($type, $cycle, $currency, $minor));
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\ExchangeRates;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\ExchangeRateResolver;
use FountainTrade\Invoicing\Contracts\Country\ExchangeRateUnavailable;
use FountainTrade\Invoicing\Contracts\Country\ManualExchangeRate;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesForeignCurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class HungarianExchangeRateResolverTest extends TestCase
{
    use PreparesForeignCurrency;
    use RefreshDatabase;

    public function test_the_mnb_rate_is_the_latest_published_on_or_before_the_fulfilment_day(): void
    {
        [$tenantId] = $this->foreignTenant();
        $this->actAsTenant($tenantId);
        $this->seedRates();
        $this->declareBasis($tenantId, 'mnb');

        $weekday = $this->resolver()->resolve($tenantId, 'EUR', CarbonImmutable::parse('2026-12-15'), null);
        $saturday = $this->resolver()->resolve($tenantId, 'EUR', CarbonImmutable::parse('2026-12-13'), null);

        $this->assertSame(['368.080000', 'mnb', '2026-12-15'], [$weekday->rate, $weekday->source, $weekday->date->toDateString()]);
        $this->assertSame(['368.310000', 'mnb', '2026-12-11'], [$saturday->rate, $saturday->source, $saturday->date->toDateString()]);
    }

    public function test_the_ecb_rate_is_the_forint_per_euro_rate_or_a_cross_rate_through_the_euro(): void
    {
        [$tenantId] = $this->foreignTenant();
        $this->actAsTenant($tenantId);
        $this->seedRates();
        $this->declareBasis($tenantId, 'ecb');

        $euro = $this->resolver()->resolve($tenantId, 'EUR', CarbonImmutable::parse('2026-12-14'), null);
        $dollar = $this->resolver()->resolve($tenantId, 'USD', CarbonImmutable::parse('2026-12-14'), null);

        $this->assertSame(['365.680000', 'ecb'], [$euro->rate, $euro->source]);
        $this->assertSame(['341.406031', 'ecb'], [$dollar->rate, $dollar->source]);
    }

    public function test_a_day_without_both_ecb_rows_falls_back_to_the_previous_complete_day(): void
    {
        [$tenantId] = $this->foreignTenant();
        $this->actAsTenant($tenantId);
        $this->seedRates();
        $this->declareBasis($tenantId, 'ecb');

        $dollar = $this->resolver()->resolve($tenantId, 'USD', CarbonImmutable::parse('2026-12-14'), null);
        $this->assertSame('2026-12-14', $dollar->date->toDateString());
        $this->assertRefused(ExchangeRateUnavailable::RATE_NOT_PUBLISHED, fn () => $this->resolver()->resolve($tenantId, 'USD', CarbonImmutable::parse('2026-12-12'), null));
    }

    public function test_an_official_rate_is_refused_without_the_tenant_declaration_or_with_a_stale_table(): void
    {
        [$tenantId] = $this->foreignTenant();
        $this->actAsTenant($tenantId);
        $this->seedRates();

        $this->assertRefused(ExchangeRateUnavailable::BASIS_NOT_DECLARED, fn () => $this->resolver()->resolve($tenantId, 'EUR', CarbonImmutable::parse('2026-12-14'), null));

        $this->declareBasis($tenantId, 'mnb');
        $this->assertRefused(ExchangeRateUnavailable::RATE_NOT_PUBLISHED, fn () => $this->resolver()->resolve($tenantId, 'EUR', CarbonImmutable::parse('2027-02-01'), null));
        $this->assertRefused(ExchangeRateUnavailable::RATE_NOT_PUBLISHED, fn () => $this->resolver()->resolve($tenantId, 'USD', CarbonImmutable::parse('2026-12-01'), null));
    }

    public function test_the_declaration_of_one_tenant_does_not_allow_the_official_rate_of_another(): void
    {
        [$declared] = $this->foreignTenant();
        [$other] = $this->foreignTenant();
        $this->seedRates();
        $this->declareBasis($declared, 'mnb');

        $this->assertRefused(ExchangeRateUnavailable::BASIS_NOT_DECLARED, fn () => $this->resolver()->resolve($other, 'EUR', CarbonImmutable::parse('2026-12-14'), null));
    }

    public function test_a_manual_rate_needs_the_manual_declaration_a_source_name_and_a_valid_rate(): void
    {
        [$tenantId] = $this->foreignTenant();
        $this->actAsTenant($tenantId);
        $on = CarbonImmutable::parse('2026-12-14');
        $this->declareBasis($tenantId, 'manual');

        $rate = $this->resolver()->resolve($tenantId, 'EUR', $on, new ManualExchangeRate('371,5', 'OTP Bank eladási árfolyam', CarbonImmutable::parse('2026-12-14')));
        $this->assertSame(['371.500000', 'manual:OTP Bank eladási árfolyam', '2026-12-14'], [$rate->rate, $rate->source, $rate->date->toDateString()]);

        $this->assertRefused(ExchangeRateUnavailable::MANUAL_RATE_REQUIRED, fn () => $this->resolver()->resolve($tenantId, 'EUR', $on, null));

        foreach ([['0', 'Bank'], ['abc', 'Bank'], ['371.5', 'ab'], ['371.5', "Ba\x00nk"], ['1234567890', 'Bank']] as [$value, $name]) {
            $this->assertRefused(ExchangeRateUnavailable::MANUAL_RATE_INVALID, fn () => $this->resolver()->resolve($tenantId, 'EUR', $on, new ManualExchangeRate($value, $name, $on)));
        }

        $this->assertRefused(ExchangeRateUnavailable::MANUAL_RATE_INVALID, fn () => $this->resolver()->resolve($tenantId, 'EUR', $on, new ManualExchangeRate('371.5', 'Bank', CarbonImmutable::parse('2026-12-20'))));
    }

    public function test_a_manual_rate_is_refused_when_the_tenant_declared_an_official_basis(): void
    {
        [$tenantId] = $this->foreignTenant();
        $this->actAsTenant($tenantId);
        $this->seedRates();
        $this->declareBasis($tenantId, 'mnb');
        $on = CarbonImmutable::parse('2026-12-14');

        $this->assertRefused(ExchangeRateUnavailable::MANUAL_RATE_INVALID, fn () => $this->resolver()->resolve($tenantId, 'EUR', $on, new ManualExchangeRate('371.5', 'Bank', $on)));
    }

    public function test_only_configured_currencies_of_flagged_tenants_are_supported(): void
    {
        [$flagged] = $this->foreignTenant();
        [$unflagged] = $this->foreignTenant(flag: false);
        $this->declareBasis($flagged, 'manual');

        $this->assertTrue($this->resolver()->supports($flagged, 'EUR'));
        $this->assertTrue($this->resolver()->supports($flagged, 'USD'));
        $this->assertFalse($this->resolver()->supports($flagged, 'JPY'));
        $this->assertFalse($this->resolver()->supports($flagged, 'HUF'));
        $this->assertFalse($this->resolver()->supports($unflagged, 'EUR'));
        $this->assertRefused(ExchangeRateUnavailable::CURRENCY_NOT_ENABLED, fn () => $this->resolver()->resolve($unflagged, 'EUR', CarbonImmutable::parse('2026-12-14'), null));
        $this->assertSame('HUF', $this->resolver()->taxCurrency());
    }

    private function resolver(): ExchangeRateResolver
    {
        return $this->app->make(ExchangeRateResolver::class);
    }

    private function assertRefused(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The exchange rate should have been refused.');
        } catch (ExchangeRateUnavailable $unavailable) {
            $this->assertSame($reason, $unavailable->reason);
        }
    }
}

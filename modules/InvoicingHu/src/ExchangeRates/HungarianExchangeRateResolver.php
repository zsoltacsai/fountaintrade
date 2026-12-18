<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\ExchangeRates;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Contracts\Country\DocumentExchangeRate;
use FountainTrade\Invoicing\Contracts\Country\ExchangeRateResolver;
use FountainTrade\Invoicing\Contracts\Country\ExchangeRateUnavailable;
use FountainTrade\Invoicing\Contracts\Country\ForeignCurrencyAvailability;
use FountainTrade\Invoicing\Contracts\Country\ManualExchangeRate;
use Illuminate\Support\Facades\DB;

final readonly class HungarianExchangeRateResolver implements ExchangeRateResolver
{
    public const string TAX_CURRENCY = 'HUF';

    public const string MANUAL_PREFIX = 'manual:';

    private const string RATE_FORMAT = '/^\d{1,8}(\.\d{1,6})?$/';

    private const string SOURCE_NAME_FORMAT = '/^[^\p{C}]{3,48}$/u';

    public function __construct(private FeatureFlags $features) {}

    public function taxCurrency(): string
    {
        return self::TAX_CURRENCY;
    }

    public function supports(int $tenantId, string $currencyCode): bool
    {
        return in_array($currencyCode, self::currencies(), true)
            && $this->features->active(ExchangeRateSettings::FLAG, new FeatureContext($tenantId));
    }

    public function availability(int $tenantId): ?ForeignCurrencyAvailability
    {
        $currencies = self::currencies();

        if ($currencies === [] || ! $this->features->active(ExchangeRateSettings::FLAG, new FeatureContext($tenantId))) {
            return null;
        }

        $basis = DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->value('basis');

        return new ForeignCurrencyAvailability(
            self::TAX_CURRENCY,
            $currencies,
            is_string($basis) ? ExchangeRateBasis::tryFrom($basis)?->value : null,
        );
    }

    /**
     * @return list<string>
     */
    public static function currencies(): array
    {
        /** @var list<string> $configured */
        $configured = array_values(array_filter((array) config('invoicing-hu.foreign_currencies', []), is_string(...)));

        return array_values(array_diff($configured, [self::TAX_CURRENCY]));
    }

    public function resolve(int $tenantId, string $currencyCode, CarbonImmutable $on, ?ManualExchangeRate $manual): DocumentExchangeRate
    {
        if (! $this->supports($tenantId, $currencyCode)) {
            throw ExchangeRateUnavailable::because(ExchangeRateUnavailable::CURRENCY_NOT_ENABLED);
        }

        $setting = DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->first();
        $basis = $setting === null ? null : ExchangeRateBasis::tryFrom((string) $setting->basis);

        if ($basis === null) {
            throw ExchangeRateUnavailable::because(ExchangeRateUnavailable::BASIS_NOT_DECLARED);
        }

        if ($basis === ExchangeRateBasis::Manual) {
            return $this->manual($manual, $on);
        }

        if ($manual !== null) {
            throw ExchangeRateUnavailable::because(ExchangeRateUnavailable::MANUAL_RATE_INVALID);
        }

        return $this->official($basis, $currencyCode, $on);
    }

    private function manual(?ManualExchangeRate $manual, CarbonImmutable $on): DocumentExchangeRate
    {
        if ($manual === null) {
            throw ExchangeRateUnavailable::because(ExchangeRateUnavailable::MANUAL_RATE_REQUIRED);
        }

        $name = trim($manual->sourceName);
        $rate = str_replace(',', '.', trim($manual->rate));

        if (
            preg_match(self::RATE_FORMAT, $rate) !== 1
            || BigDecimal::of($rate)->isLessThanOrEqualTo(0)
            || preg_match(self::SOURCE_NAME_FORMAT, $name) !== 1
            || $manual->date->startOfDay()->greaterThan($on->startOfDay())
        ) {
            throw ExchangeRateUnavailable::because(ExchangeRateUnavailable::MANUAL_RATE_INVALID);
        }

        return new DocumentExchangeRate(self::normalize($rate), mb_substr(self::MANUAL_PREFIX.$name, 0, 64), $manual->date->startOfDay());
    }

    private function official(ExchangeRateBasis $basis, string $currencyCode, CarbonImmutable $on): DocumentExchangeRate
    {
        $lookback = max(1, (int) config('invoicing-hu.exchange_rates.lookback_days', 10));
        $from = $on->startOfDay()->subDays($lookback)->toDateString();
        $to = $on->startOfDay()->toDateString();

        $rows = DB::table('invoicinghu_exchange_rates')
            ->where('source', $basis->value)
            ->whereIn('currency', $basis === ExchangeRateBasis::Ecb ? [$currencyCode, self::TAX_CURRENCY] : [$currencyCode])
            ->whereBetween('rate_date', [$from, $to])
            ->orderByDesc('rate_date')
            ->get(['currency', 'rate_date', 'rate']);

        $byDate = [];

        foreach ($rows as $row) {
            $byDate[substr((string) $row->rate_date, 0, 10)][(string) $row->currency] = (string) $row->rate;
        }

        foreach ($byDate as $date => $rates) {
            $rate = $basis === ExchangeRateBasis::Mnb ? ($rates[$currencyCode] ?? null) : $this->crossRate($rates, $currencyCode);

            if ($rate !== null && BigDecimal::of($rate)->isGreaterThan(0)) {
                return new DocumentExchangeRate(self::normalize($rate), $basis->value, CarbonImmutable::parse($date)->startOfDay());
            }
        }

        throw ExchangeRateUnavailable::because(ExchangeRateUnavailable::RATE_NOT_PUBLISHED);
    }

    /**
     * @param  array<string, string>  $rates
     */
    private function crossRate(array $rates, string $currencyCode): ?string
    {
        $hufPerEuro = $rates[self::TAX_CURRENCY] ?? null;
        $unitsPerEuro = $currencyCode === 'EUR' ? '1' : ($rates[$currencyCode] ?? null);

        if ($hufPerEuro === null || $unitsPerEuro === null || BigDecimal::of($unitsPerEuro)->isLessThanOrEqualTo(0)) {
            return null;
        }

        return (string) BigDecimal::of($hufPerEuro)->dividedBy($unitsPerEuro, 6, RoundingMode::HalfUp);
    }

    private static function normalize(string $rate): string
    {
        return (string) BigDecimal::of($rate)->toScale(6, RoundingMode::HalfUp);
    }
}

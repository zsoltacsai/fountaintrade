<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Models\Product;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;

final class ProductPricing
{
    public const int TOLERANCE_BASIS_POINTS = 50;

    public const string PRICE_PATTERN = '/^\d{1,12}(\.\d{1,6})?$/';

    private const string MAX_PRICE_MAJOR = '999999999999.999999';

    private const array PRICE_FIELDS = ['sale_price_net', 'sale_price_gross', 'purchase_price_net'];

    /** @var array<int, array{country: string, currency: string}> */
    private array $profiles = [];

    /** @var array<string, array{day: string, rates: list<VatRateData>}> */
    private array $rateLists = [];

    public function __construct(
        private readonly TenantContext $tenants,
        private readonly TenantDirectory $directory,
        private readonly VatRateResolver $resolver,
        private readonly VatCalculator $calculator,
    ) {}

    public function countryCode(): string
    {
        return $this->profile()['country'];
    }

    public function currencyCode(): string
    {
        return $this->profile()['currency'];
    }

    public function rate(?string $code): ?VatRateData
    {
        if ($code === null || $code === '') {
            return null;
        }

        foreach ($this->rates() as $rate) {
            if ($rate->code === $code) {
                return $rate;
            }
        }

        return null;
    }

    /**
     * @return list<VatRateData>
     */
    public function rates(): array
    {
        $country = $this->countryCode();
        $today = now()->toDateString();

        if (! isset($this->rateLists[$country]) || $this->rateLists[$country]['day'] !== $today) {
            $this->rateLists[$country] = ['day' => $today, 'rates' => $this->resolver->forCountry($country)];
        }

        return $this->rateLists[$country]['rates'];
    }

    public function minor(string $decimal, ?string $currencyCode = null): int
    {
        return Money::ofMajor($decimal, $currencyCode ?? $this->currencyCode(), RoundingRule::HalfUp)->minorAmount();
    }

    public function major(int $minor, ?string $currencyCode = null): string
    {
        return Money::ofMinor($minor, $currencyCode ?? $this->currencyCode())->majorAmount();
    }

    /**
     * @param  array<string, mixed>  $provided
     */
    public function resolve(array $provided, ?Product $existing): PricingResult
    {
        $keys = [...self::PRICE_FIELDS, 'vat_rate_code'];

        if (array_all($keys, static fn (string $key): bool => ! array_key_exists($key, $provided))) {
            return PricingResult::untouched();
        }

        $issues = [];
        $currency = $existing->price_currency ?? $this->currencyCode();
        $values = [];

        foreach (self::PRICE_FIELDS as $field) {
            if (! array_key_exists($field, $provided)) {
                $values[$field] = $existing?->{$field};

                continue;
            }

            $values[$field] = $this->parse($provided[$field], $field, $currency, $issues);
        }

        $code = array_key_exists('vat_rate_code', $provided) ? $this->stringOrNull($provided['vat_rate_code']) : $existing?->vat_rate_code;
        $rate = $this->rate($code);

        if ($code !== null && $rate === null) {
            $issues[] = new ProductIssue('unknown_vat_rate', 'vat_rate_code');
        }

        [$net, $gross] = $this->completeSale($values['sale_price_net'], $values['sale_price_gross'], $provided, $rate, $currency, $issues);
        $limit = $this->minor(self::MAX_PRICE_MAJOR, $currency);

        if ($net !== null && $net > $limit) {
            $issues[] = new ProductIssue('invalid_price', 'sale_price_net');
            $net = null;
        }

        if ($gross !== null && $gross > $limit) {
            $issues[] = new ProductIssue('invalid_price', 'sale_price_gross');
            $gross = null;
        }

        return new PricingResult(true, $net, $gross, $values['purchase_price_net'], $code, $currency, $issues);
    }

    /**
     * @param  array<string, mixed>  $provided
     * @param  list<ProductIssue>  $issues
     * @return array{0: int|null, 1: int|null}
     */
    private function completeSale(?int $net, ?int $gross, array $provided, ?VatRateData $rate, string $currency, array &$issues): array
    {
        $netProvided = array_key_exists('sale_price_net', $provided);
        $grossProvided = array_key_exists('sale_price_gross', $provided);

        if (! $netProvided && ! $grossProvided) {
            if ($net !== null && $gross !== null && $rate !== null && array_key_exists('vat_rate_code', $provided) && ! $this->consistent($net, $gross, $rate, $currency)) {
                $issues[] = new ProductIssue('price_vat_mismatch', 'sale_price_gross');
            }

            return [$net, $gross];
        }

        if ($netProvided && $grossProvided && $net === null && $gross === null) {
            return [null, null];
        }

        if ($rate !== null && $netProvided && $net === null && ! $grossProvided) {
            return [null, null];
        }

        if ($net !== null && $gross !== null && $netProvided && $grossProvided) {
            if ($rate !== null && ! $this->consistent($net, $gross, $rate, $currency)) {
                $issues[] = new ProductIssue('price_vat_mismatch', 'sale_price_gross');
            }

            return [$net, $gross];
        }

        if ($net !== null && $netProvided) {
            return [$net, $rate === null ? ($grossProvided ? $gross : null) : $this->grossOf($net, $rate, $currency)];
        }

        if ($gross !== null) {
            return [$rate === null ? ($netProvided ? $net : null) : $this->netOf($gross, $rate, $currency), $gross];
        }

        return [$net, $gross];
    }

    private function consistent(int $net, int $gross, VatRateData $rate, string $currency): bool
    {
        $expected = $this->grossOf($net, $rate, $currency);
        $unit = Money::ofMajor('1', $currency)->minorAmount();
        $tolerance = max($unit, (int) ceil($gross * self::TOLERANCE_BASIS_POINTS / 10000));

        return abs($gross - $expected) <= $tolerance;
    }

    private function grossOf(int $net, VatRateData $rate, string $currency): int
    {
        return $this->calculator->fromNet(Money::ofMinor($net, $currency), $rate->rateBasisPoints, $rate->code)->gross->minorAmount();
    }

    private function netOf(int $gross, VatRateData $rate, string $currency): int
    {
        return $this->calculator->fromGross(Money::ofMinor($gross, $currency), $rate->rateBasisPoints, $rate->code)->net->minorAmount();
    }

    /**
     * @param  list<ProductIssue>  $issues
     */
    private function parse(mixed $value, string $field, string $currency, array &$issues): ?int
    {
        if ($value !== null && ! is_string($value) && ! is_int($value) && ! is_float($value)) {
            $issues[] = new ProductIssue('invalid_price', $field);

            return null;
        }

        $text = $this->stringOrNull($value);

        if ($text === null) {
            return null;
        }

        if (str_starts_with($text, '-')) {
            $issues[] = new ProductIssue('negative_price', $field);

            return null;
        }

        if (preg_match(self::PRICE_PATTERN, $text) !== 1 || $this->isAmbiguousGrouping($text, $currency)) {
            $issues[] = new ProductIssue('invalid_price', $field);

            return null;
        }

        return $this->minor($text, $currency);
    }

    private function isAmbiguousGrouping(string $text, string $currency): bool
    {
        return preg_match('/^\d{1,3}\.\d{3}$/', $text) === 1 && Currency::of($currency)->fractionDigits < 3;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return array{country: string, currency: string}
     */
    private function profile(): array
    {
        $tenantId = (int) ($this->tenants->currentTenantId() ?? 0);

        if (! isset($this->profiles[$tenantId])) {
            $summary = $tenantId > 0 ? $this->directory->find($tenantId)?->summary : null;
            $this->profiles[$tenantId] = [
                'country' => $summary->countryCode ?? 'HU',
                'currency' => Currency::of($summary->currencyCode ?? 'HUF')->code,
            ];
        }

        return $this->profiles[$tenantId];
    }
}

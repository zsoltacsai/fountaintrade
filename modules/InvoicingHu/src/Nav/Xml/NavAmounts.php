<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav\Xml;

use Brick\Math\BigDecimal;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\TaxCurrencyAllocation;
use FountainTrade\Invoicing\Contracts\Country\TaxCurrencyAmounts;
use FountainTrade\Invoicing\Contracts\Country\TaxCurrencyConverter;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;

final readonly class NavAmounts
{
    private function __construct(
        private int $digits,
        private ?TaxCurrencyConverter $converter,
        private ?TaxCurrencyAllocation $allocation,
        private string $rate,
    ) {}

    /**
     * @param  list<InvoiceLineData>  $lines
     *
     * @throws InvoiceDataUnbuildable
     */
    public static function for(DocumentDraft $draft, array $lines): self
    {
        $digits = Currency::of($draft->currencyCode)->fractionDigits;

        if ($draft->currencyCode === HungarianInvoiceProfile::CURRENCY) {
            return new self($digits, null, null, '1');
        }

        $rate = $draft->exchangeRate?->rate;

        if ($rate === null) {
            throw InvoiceDataUnbuildable::because(['exchange_rate: required']);
        }

        if (preg_match('/^\d{1,8}(\.\d{1,6})?$/D', $rate) !== 1 || BigDecimal::of($rate)->isLessThanOrEqualTo(0)) {
            throw InvoiceDataUnbuildable::because(['exchange_rate: invalid']);
        }

        $converter = new TaxCurrencyConverter($draft->currencyCode, HungarianInvoiceProfile::CURRENCY, $rate);

        return new self($digits, $converter, $converter->allocate($lines), $rate);
    }

    public function rate(): string
    {
        return $this->rate;
    }

    public function currency(int $minor): string
    {
        return BigDecimal::ofUnscaledValue($minor, $this->digits)->toScale(max($this->digits, 2))->__toString();
    }

    public function line(int $index, InvoiceLineData $line): TaxCurrencyAmounts
    {
        return $this->allocation?->lines[$index] ?? new TaxCurrencyAmounts($line->netTotal, $line->vatTotal);
    }

    public function summary(int $vatRateBasisPoints, ?string $vatRateCode, int $netTotal, int $vatTotal): TaxCurrencyAmounts
    {
        return $this->allocation?->summary[TaxCurrencyAllocation::key($vatRateBasisPoints, $vatRateCode)] ?? new TaxCurrencyAmounts($netTotal, $vatTotal);
    }

    public function total(int $netTotal, int $vatTotal): TaxCurrencyAmounts
    {
        return $this->allocation === null ? new TaxCurrencyAmounts($netTotal, $vatTotal) : $this->allocation->total;
    }

    public function tax(int $taxMinor): string
    {
        return BigDecimal::ofUnscaledValue($taxMinor, 0)->toScale(2)->__toString();
    }

    public function price(int $minor): string
    {
        return $this->digits === 0 ? (string) $minor : BigDecimal::ofUnscaledValue($minor, $this->digits)->__toString();
    }

    public function taxPrice(int $minor): string
    {
        return $this->converter === null ? $this->price($minor) : $this->converter->convertToScale($minor, 2)->__toString();
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav\Xml;

use Brick\Math\BigDecimal;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\TaxCurrencyConverter;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;

final readonly class NavAmounts
{
    private function __construct(private int $digits, private ?TaxCurrencyConverter $converter) {}

    public static function for(DocumentDraft $draft): self
    {
        return new self(Currency::of($draft->currencyCode)->fractionDigits, $draft->taxCurrencyConverter(HungarianInvoiceProfile::CURRENCY));
    }

    public function rate(?string $rate): string
    {
        return $rate === null || $this->converter === null ? '1' : $rate;
    }

    public function currency(int $minor): string
    {
        return BigDecimal::ofUnscaledValue($minor, $this->digits)->toScale(max($this->digits, 2))->__toString();
    }

    public function taxMinor(int $minor): int
    {
        return $this->converter === null ? $minor : $this->converter->convert($minor);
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

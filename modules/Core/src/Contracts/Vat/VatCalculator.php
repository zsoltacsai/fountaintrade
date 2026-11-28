<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Vat;

use DateTimeInterface;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;

interface VatCalculator
{
    public function fromNet(
        Money $net,
        int $rateBasisPoints,
        ?string $rateCode = null,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatBreakdown;

    public function fromGross(
        Money $gross,
        int $rateBasisPoints,
        ?string $rateCode = null,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatBreakdown;

    public function fromNetForCountry(
        Money $net,
        string $countryCode,
        string $rateCode = 'standard',
        ?DateTimeInterface $date = null,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatBreakdown;

    public function fromGrossForCountry(
        Money $gross,
        string $countryCode,
        string $rateCode = 'standard',
        ?DateTimeInterface $date = null,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatBreakdown;

    /**
     * @param  list<VatLineInput>  $lines
     */
    public function summarize(
        array $lines,
        VatRoundingStrategy $strategy = VatRoundingStrategy::PerLine,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatSummary;

    /**
     * @param  list<VatCountryLineInput>  $lines
     */
    public function summarizeForCountry(
        array $lines,
        string $countryCode,
        ?DateTimeInterface $date = null,
        VatRoundingStrategy $strategy = VatRoundingStrategy::PerLine,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatSummary;

    /**
     * @param  list<VatBreakdown>  $breakdowns
     */
    public function allocateGross(
        Money $grossTotal,
        array $breakdowns,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatSummary;
}

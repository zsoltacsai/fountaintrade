<?php

declare(strict_types=1);

namespace FountainTrade\Core\Vat;

use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use DateTimeInterface;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Core\Contracts\Money\CurrencyMismatch;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Vat\VatBreakdown;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Core\Contracts\Vat\VatLineInput;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatRateSummary;
use FountainTrade\Core\Contracts\Vat\VatRoundingStrategy;
use FountainTrade\Core\Contracts\Vat\VatSummary;
use InvalidArgumentException;

final readonly class VatCalculatorService implements VatCalculator
{
    public function __construct(
        private VatRateResolver $rates,
    ) {}

    public function fromNet(
        Money $net,
        int $rateBasisPoints,
        ?string $rateCode = null,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatBreakdown {
        $this->assertStandardRounding($rounding);
        $this->assertValidRate($rateBasisPoints);

        if ($rateBasisPoints === 0) {
            return new VatBreakdown(
                net: $net,
                vat: Money::zero($net->currency),
                gross: $net,
                rateBasisPoints: 0,
                rateCode: $rateCode,
            );
        }

        $vatMinor = BigRational::of($net->amount)
            ->multipliedBy($rateBasisPoints)
            ->dividedBy(10000)
            ->toScale(0, $rounding->toBrickRoundingMode())
            ->toInt();

        $vat = Money::ofMinor($vatMinor, $net->currency);

        return new VatBreakdown(
            net: $net,
            vat: $vat,
            gross: $net->plus($vat),
            rateBasisPoints: $rateBasisPoints,
            rateCode: $rateCode,
        );
    }

    public function fromGross(
        Money $gross,
        int $rateBasisPoints,
        ?string $rateCode = null,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatBreakdown {
        $this->assertStandardRounding($rounding);
        $this->assertValidRate($rateBasisPoints);

        if ($rateBasisPoints === 0) {
            return new VatBreakdown(
                net: $gross,
                vat: Money::zero($gross->currency),
                gross: $gross,
                rateBasisPoints: 0,
                rateCode: $rateCode,
            );
        }

        $vatMinor = BigRational::of($gross->amount)
            ->multipliedBy($rateBasisPoints)
            ->dividedBy(10000 + $rateBasisPoints)
            ->toScale(0, $rounding->toBrickRoundingMode())
            ->toInt();

        $vat = Money::ofMinor($vatMinor, $gross->currency);

        return new VatBreakdown(
            net: $gross->minus($vat),
            vat: $vat,
            gross: $gross,
            rateBasisPoints: $rateBasisPoints,
            rateCode: $rateCode,
        );
    }

    public function fromNetForCountry(
        Money $net,
        string $countryCode,
        string $rateCode = 'standard',
        ?DateTimeInterface $date = null,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatBreakdown {
        $this->assertStandardRounding($rounding);
        $rate = $this->rates->resolve($countryCode, $rateCode, $date);

        return $this->fromNet($net, $rate->rateBasisPoints, $rate->code, $rounding);
    }

    public function fromGrossForCountry(
        Money $gross,
        string $countryCode,
        string $rateCode = 'standard',
        ?DateTimeInterface $date = null,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatBreakdown {
        $this->assertStandardRounding($rounding);
        $rate = $this->rates->resolve($countryCode, $rateCode, $date);

        return $this->fromGross($gross, $rate->rateBasisPoints, $rate->code, $rounding);
    }

    public function summarize(
        array $lines,
        VatRoundingStrategy $strategy = VatRoundingStrategy::PerLine,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatSummary {
        $this->assertStandardRounding($rounding);

        if ($lines === []) {
            throw new InvalidArgumentException('Cannot summarize VAT for an empty line list.');
        }

        $currency = $this->assertUniformLineCurrency($lines);
        $lineBreakdowns = [];

        foreach ($lines as $line) {
            $lineBreakdowns[] = $this->calculateLine($line, $rounding);
        }

        $byRate = match ($strategy) {
            VatRoundingStrategy::PerLine => $this->groupBreakdowns($lineBreakdowns),
            VatRoundingStrategy::Aggregate => $this->aggregateGroups($lines, $currency, $rounding),
        };

        return $this->buildSummary($lineBreakdowns, $byRate, $currency);
    }

    public function summarizeForCountry(
        array $lines,
        string $countryCode,
        ?DateTimeInterface $date = null,
        VatRoundingStrategy $strategy = VatRoundingStrategy::PerLine,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatSummary {
        $this->assertStandardRounding($rounding);

        if ($lines === []) {
            throw new InvalidArgumentException('Cannot summarize VAT for an empty line list.');
        }

        $resolvedRates = [];
        $resolvedLines = [];

        foreach ($lines as $line) {
            $resolvedRates[$line->rateCode] ??= $this->rates->resolve($countryCode, $line->rateCode, $date);
            $rate = $resolvedRates[$line->rateCode];

            $resolvedLines[] = $line->isGross
                ? VatLineInput::fromGross($line->unitPrice, $rate->rateBasisPoints, $line->quantity, $rate->code)
                : VatLineInput::fromNet($line->unitPrice, $rate->rateBasisPoints, $line->quantity, $rate->code);
        }

        return $this->summarize($resolvedLines, $strategy, $rounding);
    }

    public function allocateGross(
        Money $grossTotal,
        array $breakdowns,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): VatSummary {
        $this->assertStandardRounding($rounding);

        if ($breakdowns === []) {
            throw new InvalidArgumentException('Cannot allocate gross total across an empty breakdown list.');
        }

        $weights = [];

        foreach ($breakdowns as $breakdown) {
            if (! $breakdown->gross->currency->equals($grossTotal->currency)) {
                throw CurrencyMismatch::between($grossTotal->currency, $breakdown->gross->currency);
            }

            if ($breakdown->gross->isNegative()) {
                throw new InvalidArgumentException('Cannot allocate gross total across negative breakdown amounts.');
            }

            $weights[] = $breakdown->gross->amount;
        }

        if (array_sum($weights) <= 0) {
            throw new InvalidArgumentException('Cannot allocate gross total when all breakdown weights are zero.');
        }

        $allocatedGross = $grossTotal->allocate($weights);
        $allocatedLines = [];

        foreach ($breakdowns as $index => $breakdown) {
            $allocatedLines[] = $this->fromGross(
                gross: $allocatedGross[$index],
                rateBasisPoints: $breakdown->rateBasisPoints,
                rateCode: $breakdown->rateCode,
                rounding: $rounding,
            );
        }

        return $this->buildSummary(
            lineBreakdowns: $allocatedLines,
            byRate: $this->groupBreakdowns($allocatedLines),
            currency: $grossTotal->currency,
        );
    }

    private function calculateLine(VatLineInput $line, RoundingRule $rounding): VatBreakdown
    {
        try {
            $minor = BigRational::of($line->unitPrice->amount)
                ->multipliedBy($line->quantity)
                ->toScale(0, $rounding->toBrickRoundingMode())
                ->toInt();
        } catch (MathException $exception) {
            throw new InvalidArgumentException(sprintf('Invalid line quantity [%s].', $line->quantity), 0, $exception);
        }

        $base = Money::ofMinor($minor, $line->unitPrice->currency);

        return $line->isGross
            ? $this->fromGross($base, $line->rateBasisPoints, $line->rateCode, $rounding)
            : $this->fromNet($base, $line->rateBasisPoints, $line->rateCode, $rounding);
    }

    /**
     * @param  non-empty-array<VatLineInput>  $lines
     */
    private function assertUniformLineCurrency(array $lines): Currency
    {
        $first = reset($lines);
        $currency = $first->unitPrice->currency;

        foreach ($lines as $line) {
            if (! $line->unitPrice->currency->equals($currency)) {
                throw CurrencyMismatch::between($currency, $line->unitPrice->currency);
            }
        }

        return $currency;
    }

    /**
     * @param  list<VatBreakdown>  $breakdowns
     * @return list<VatRateSummary>
     */
    private function groupBreakdowns(array $breakdowns): array
    {
        /** @var array<string, VatRateSummary> $groups */
        $groups = [];

        foreach ($breakdowns as $breakdown) {
            $key = $this->rateKey($breakdown->rateBasisPoints, $breakdown->rateCode);

            if (! isset($groups[$key])) {
                $groups[$key] = new VatRateSummary(
                    rateBasisPoints: $breakdown->rateBasisPoints,
                    rateCode: $breakdown->rateCode,
                    net: $breakdown->net,
                    vat: $breakdown->vat,
                    gross: $breakdown->gross,
                );

                continue;
            }

            $existing = $groups[$key];
            $groups[$key] = new VatRateSummary(
                rateBasisPoints: $existing->rateBasisPoints,
                rateCode: $existing->rateCode,
                net: $existing->net->plus($breakdown->net),
                vat: $existing->vat->plus($breakdown->vat),
                gross: $existing->gross->plus($breakdown->gross),
            );
        }

        return $this->sortRateSummaries(array_values($groups));
    }

    /**
     * @param  non-empty-array<VatLineInput>  $lines
     * @return list<VatRateSummary>
     */
    private function aggregateGroups(array $lines, Currency $currency, RoundingRule $rounding): array
    {
        /** @var array<string, array{rateBasisPoints: int, rateCode: ?string, hasNet: bool, hasGross: bool, net: BigRational, gross: BigRational}> $groups */
        $groups = [];

        foreach ($lines as $line) {
            $key = $this->rateKey($line->rateBasisPoints, $line->rateCode);

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'rateBasisPoints' => $line->rateBasisPoints,
                    'rateCode' => $line->rateCode,
                    'hasNet' => false,
                    'hasGross' => false,
                    'net' => BigRational::zero(),
                    'gross' => BigRational::zero(),
                ];
            }

            try {
                $lineBase = BigRational::of($line->unitPrice->amount)->multipliedBy($line->quantity);
            } catch (MathException $exception) {
                throw new InvalidArgumentException(sprintf('Invalid line quantity [%s].', $line->quantity), 0, $exception);
            }

            if ($line->isGross) {
                $groups[$key]['hasGross'] = true;
                $lineNet = $line->rateBasisPoints === 0
                    ? $lineBase
                    : $lineBase->multipliedBy(10000)->dividedBy(10000 + $line->rateBasisPoints);
                $groups[$key]['gross'] = $groups[$key]['gross']->plus($lineBase);
                $groups[$key]['net'] = $groups[$key]['net']->plus($lineNet);
            } else {
                $groups[$key]['hasNet'] = true;
                $lineGross = $line->rateBasisPoints === 0
                    ? $lineBase
                    : $lineBase->multipliedBy(10000 + $line->rateBasisPoints)->dividedBy(10000);
                $groups[$key]['net'] = $groups[$key]['net']->plus($lineBase);
                $groups[$key]['gross'] = $groups[$key]['gross']->plus($lineGross);
            }
        }

        $summaries = [];

        foreach ($groups as $group) {
            $mode = $rounding->toBrickRoundingMode();

            if ($group['hasGross'] && ! $group['hasNet']) {
                $grossMinor = $group['gross']->toScale(0, $mode)->toInt();
                $breakdown = $this->fromGross(Money::ofMinor($grossMinor, $currency), $group['rateBasisPoints'], $group['rateCode'], $rounding);
            } elseif ($group['hasNet'] && ! $group['hasGross']) {
                $netMinor = $group['net']->toScale(0, $mode)->toInt();
                $breakdown = $this->fromNet(Money::ofMinor($netMinor, $currency), $group['rateBasisPoints'], $group['rateCode'], $rounding);
            } else {
                $netMinor = $group['net']->toScale(0, $mode)->toInt();
                $vatMinor = $group['gross']->minus($group['net'])->toScale(0, $mode)->toInt();
                $netMoney = Money::ofMinor($netMinor, $currency);
                $vatMoney = Money::ofMinor($vatMinor, $currency);
                $breakdown = new VatBreakdown(
                    net: $netMoney,
                    vat: $vatMoney,
                    gross: $netMoney->plus($vatMoney),
                    rateBasisPoints: $group['rateBasisPoints'],
                    rateCode: $group['rateCode'],
                );
            }

            $summaries[] = new VatRateSummary(
                rateBasisPoints: $breakdown->rateBasisPoints,
                rateCode: $breakdown->rateCode,
                net: $breakdown->net,
                vat: $breakdown->vat,
                gross: $breakdown->gross,
            );
        }

        return $this->sortRateSummaries($summaries);
    }

    /**
     * @param  list<VatBreakdown>  $lineBreakdowns
     * @param  list<VatRateSummary>  $byRate
     */
    private function buildSummary(array $lineBreakdowns, array $byRate, Currency $currency): VatSummary
    {
        $totalNet = Money::zero($currency);
        $totalVat = Money::zero($currency);
        $totalGross = Money::zero($currency);

        foreach ($byRate as $group) {
            $totalNet = $totalNet->plus($group->net);
            $totalVat = $totalVat->plus($group->vat);
            $totalGross = $totalGross->plus($group->gross);
        }

        return new VatSummary(
            lines: $lineBreakdowns,
            byRate: $byRate,
            totalNet: $totalNet,
            totalVat: $totalVat,
            totalGross: $totalGross,
        );
    }

    /**
     * @param  list<VatRateSummary>  $summaries
     * @return list<VatRateSummary>
     */
    private function sortRateSummaries(array $summaries): array
    {
        usort($summaries, static fn (VatRateSummary $a, VatRateSummary $b): int => [$b->rateBasisPoints, $a->rateCode ?? ''] <=> [$a->rateBasisPoints, $b->rateCode ?? '']);

        return $summaries;
    }

    private function rateKey(int $rateBasisPoints, ?string $rateCode): string
    {
        return $rateBasisPoints.'|'.($rateCode ?? '');
    }

    private function assertValidRate(int $rateBasisPoints): void
    {
        if ($rateBasisPoints < 0) {
            throw new InvalidArgumentException('VAT rate basis points cannot be negative.');
        }
    }

    private function assertStandardRounding(RoundingRule $rounding): void
    {
        if ($rounding === RoundingRule::Cash5 || $rounding === RoundingRule::Ending90) {
            throw new InvalidArgumentException(sprintf(
                'Rounding rule [%s] cannot be used for VAT calculations; apply Money::round() to the final gross amount instead.',
                $rounding->value,
            ));
        }
    }
}

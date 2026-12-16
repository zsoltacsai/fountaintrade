<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Services;

use FountainTrade\Invoicing\Contracts\InvoiceData;

final readonly class BillingoDocumentVerifier
{
    public const string UNVERIFIABLE = 'provider_document_unverifiable';

    public const string TOTALS_MISMATCH = 'provider_totals_mismatch';

    public const string ITEMS_MISMATCH = 'provider_items_mismatch';

    private const float NET_ROUNDING_TOLERANCE = 0.5;

    private const float VAT_ALLOCATION_LIMIT = 1.0;

    private const float RATE_ROUNDING_TOLERANCE = 0.5;

    private const float NET_DEVIATION_CAP_PER_CODE = 1.0;

    private const float VAT_DEVIATION_CAP_PER_CODE = 2.0;

    private const float PROVIDER_SUM_TOLERANCE = 0.011;

    public function __construct(private BillingoTenantMappingDirectory $mappings) {}

    /**
     * @param  array<array-key, mixed>  $document
     */
    public function mismatch(InvoiceData $invoice, array $document): ?string
    {
        $summary = $document['summary'] ?? null;
        $items = $document['items'] ?? null;

        if (! is_array($summary) || ! is_array($items)) {
            return self::UNVERIFIABLE;
        }

        $net = $this->wholeAmount($summary['net_amount_local'] ?? null);
        $vat = $this->wholeAmount($summary['vat_amount_local'] ?? null);
        $gross = $this->wholeAmount($summary['gross_amount_local'] ?? null);

        if ($net === null || $vat === null || $gross === null || ! is_array($summary['vat_rate_summary'] ?? null)) {
            return self::UNVERIFIABLE;
        }

        if ($net !== $invoice->netTotal || $vat !== $invoice->vatTotal || $gross !== $invoice->grossTotal) {
            return self::TOTALS_MISMATCH;
        }

        if (array_key_exists('gross_total', $document) && $this->wholeAmount($document['gross_total']) !== $invoice->grossTotal) {
            return self::TOTALS_MISMATCH;
        }

        $expectedRates = $this->expectedRateSummary($invoice);

        if ($expectedRates === null) {
            return self::UNVERIFIABLE;
        }

        if ($this->rateSummary($summary['vat_rate_summary']) !== $expectedRates) {
            return self::TOTALS_MISMATCH;
        }

        return $this->itemsMismatch($invoice, array_values($items));
    }

    /**
     * @param  list<mixed>  $items
     */
    private function itemsMismatch(InvoiceData $invoice, array $items): ?string
    {
        if (count($items) !== count($invoice->lines)) {
            return self::ITEMS_MISMATCH;
        }

        $unverifiable = false;
        $perCode = [];

        foreach ($invoice->lines as $position => $line) {
            $item = $items[$position];

            if (! is_array($item)) {
                return self::ITEMS_MISMATCH;
            }

            $code = $line->vatRateCode === null ? null : $this->mappings->vatCodeFor($line->vatRateCode, $line->vatRateBasisPoints);
            $quantity = $item['quantity'] ?? null;
            $unitPrice = $item['net_unit_amount'] ?? null;

            if (
                ! is_string($item['name'] ?? null)
                || $this->collapse($item['name']) !== $this->collapse($line->description)
                || $code === null
                || ($item['vat'] ?? null) !== $code
                || ! (is_int($quantity) || is_float($quantity))
                || abs((float) $quantity - (float) $line->quantity) > 0.0005
                || ! (is_int($unitPrice) || is_float($unitPrice))
                || abs((float) $unitPrice - $line->unitPriceNet) > 0.0005
            ) {
                return self::ITEMS_MISMATCH;
            }

            $net = $item['net_amount'] ?? null;
            $vat = $item['vat_amount'] ?? null;
            $gross = $item['gross_amount'] ?? null;

            if (! (is_int($net) || is_float($net)) || ! (is_int($vat) || is_float($vat)) || ! (is_int($gross) || is_float($gross))) {
                $unverifiable = true;

                continue;
            }

            $netDeviation = (float) $net - $line->netTotal;
            $vatDeviation = (float) $vat - $line->vatTotal;

            if (
                abs($netDeviation) > self::NET_ROUNDING_TOLERANCE
                || abs($vatDeviation) >= self::VAT_ALLOCATION_LIMIT
                || abs((float) $gross - ((float) $net + (float) $vat)) > self::PROVIDER_SUM_TOLERANCE
            ) {
                return self::ITEMS_MISMATCH;
            }

            $current = $perCode[$code] ?? ['net' => 0.0, 'vat' => 0.0, 'vat_abs' => 0.0, 'net_vat' => 0.0];
            $perCode[$code] = [
                'net' => $current['net'] + abs($netDeviation),
                'vat' => $current['vat'] + $vatDeviation,
                'vat_abs' => $current['vat_abs'] + abs($vatDeviation),
                'net_vat' => $current['net_vat'] + abs($netDeviation) * $line->vatRateBasisPoints / 10000,
            ];
        }

        foreach ($perCode as $totals) {
            if (
                $totals['net'] > self::NET_DEVIATION_CAP_PER_CODE
                || $totals['vat_abs'] > self::VAT_DEVIATION_CAP_PER_CODE
                || abs($totals['vat']) > self::RATE_ROUNDING_TOLERANCE + $totals['net_vat'] + self::PROVIDER_SUM_TOLERANCE
            ) {
                return self::ITEMS_MISMATCH;
            }
        }

        return $unverifiable ? self::UNVERIFIABLE : null;
    }

    /**
     * @return array<string, array{int, int, int}>|null
     */
    private function expectedRateSummary(InvoiceData $invoice): ?array
    {
        $expected = [];

        foreach ($invoice->lines as $line) {
            $code = $line->vatRateCode === null ? null : $this->mappings->vatCodeFor($line->vatRateCode, $line->vatRateBasisPoints);

            if ($code === null) {
                return null;
            }

            $current = $expected[$code] ?? [0, 0, 0];
            $expected[$code] = [$current[0] + $line->netTotal, $current[1] + $line->vatTotal, $current[2] + $line->grossTotal];
        }

        ksort($expected);

        return $expected;
    }

    /**
     * @param  array<array-key, mixed>  $rates
     * @return array<string, array{int, int, int}>|null
     */
    private function rateSummary(array $rates): ?array
    {
        $actual = [];

        foreach ($rates as $rate) {
            $net = is_array($rate) ? $this->wholeAmount($rate['vat_rate_net_amount'] ?? null) : null;
            $vat = is_array($rate) ? $this->wholeAmount($rate['vat_rate_vat_amount_local'] ?? null) : null;
            $gross = is_array($rate) ? $this->wholeAmount($rate['vat_rate_gross_amount'] ?? null) : null;

            if (! is_array($rate) || ! is_string($rate['vat_name'] ?? null) || $net === null || $vat === null || $gross === null || isset($actual[$rate['vat_name']])) {
                return null;
            }

            $actual[$rate['vat_name']] = [$net, $vat, $gross];
        }

        ksort($actual);

        return $actual;
    }

    private function wholeAmount(mixed $value): ?int
    {
        if (! is_int($value) && ! is_float($value)) {
            return null;
        }

        return abs($value - round($value)) < 0.000001 ? (int) round($value) : null;
    }

    private function collapse(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}

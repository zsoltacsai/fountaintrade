<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Incoming;

use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use InvalidArgumentException;
use SimpleXMLElement;

final readonly class IncomingInvoiceReader
{
    private const int MAX_LINES = 5000;

    public function read(string $xml): IncomingInvoiceData
    {
        $document = $this->parse($xml);
        $number = $this->first($document, 'invoiceNumber');

        if ($number === null || $number === '' || mb_strlen($number) > 50) {
            throw new IncomingInvoiceUnreadable('invoice_number_missing');
        }

        $detail = $this->node($document, '//*[local-name()="invoiceDetail"]');

        if ($detail === null) {
            throw new IncomingInvoiceUnreadable('currency_missing');
        }

        $currency = $this->child($detail, 'currencyCode');

        if ($currency === null || preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            throw new IncomingInvoiceUnreadable('currency_missing');
        }

        $modification = $this->first($document, 'modificationIndex');
        $original = $this->first($document, 'originalInvoiceNumber');

        $lines = $this->lines($document, $currency);
        $summaries = $this->summaries($document, $currency);
        $net = $this->minor($this->first($document, 'invoiceNetAmount'), $currency);
        $vat = $this->minor($this->first($document, 'invoiceVatAmount'), $currency);
        $gross = $this->minor($this->first($document, 'invoiceGrossAmount'), $currency);

        return new IncomingInvoiceData(
            $number,
            $currency,
            $this->supplierAddress($document),
            $this->date($this->child($detail, 'invoiceDeliveryDate')),
            $this->date($this->child($detail, 'paymentDate')),
            $this->limited($this->child($detail, 'paymentMethod'), 32),
            $original !== null && $original !== '' && mb_strlen($original) <= 50 ? $original : null,
            $modification !== null && ctype_digit($modification) ? (int) $modification : null,
            $net,
            $vat,
            $gross,
            $lines,
            $summaries,
        );
    }

    private function supplierAddress(SimpleXMLElement $document): ?string
    {
        $address = $this->node($document, '//*[local-name()="supplierInfo"]/*[local-name()="supplierAddress"]');

        if ($address === null) {
            return null;
        }

        $country = $this->deep($address, 'countryCode');
        $place = trim(($this->deep($address, 'postalCode') ?? '').' '.($this->deep($address, 'city') ?? ''));
        $street = trim(implode(' ', array_filter([
            $this->deep($address, 'streetName'),
            $this->deep($address, 'publicPlaceCategory'),
            $this->deep($address, 'number'),
            $this->deep($address, 'additionalAddressDetail'),
        ], static fn (?string $part): bool => $part !== null && $part !== '')));
        $parts = array_filter([$country !== null && $country !== 'HU' ? $country : null, $place, $street], static fn (?string $part): bool => $part !== null && $part !== '');

        return $this->limited(implode(', ', $parts), 512);
    }

    private function parse(string $xml): SimpleXMLElement
    {
        if ($xml === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new IncomingInvoiceUnreadable('xml_invalid');
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $document = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $document instanceof SimpleXMLElement) {
            throw new IncomingInvoiceUnreadable('xml_invalid');
        }

        return $document;
    }

    /**
     * @return list<IncomingInvoiceLineData>
     */
    private function lines(SimpleXMLElement $document, string $currency): array
    {
        $nodes = $document->xpath('//*[local-name()="invoiceLines"]/*[local-name()="line"]') ?: [];

        if (count($nodes) > self::MAX_LINES) {
            throw new IncomingInvoiceUnreadable('too_many_lines');
        }

        $lines = [];

        foreach ($nodes as $position => $line) {
            $number = $this->child($line, 'lineNumber');
            $amounts = $this->node($line, './*[local-name()="lineAmountsNormal" or local-name()="lineAmountsSimplified"]');
            $rate = $amounts === null ? null : $this->node($amounts, './*[local-name()="lineVatRate"]');
            [$basisPoints, $label] = $this->rate($rate);
            $net = $amounts === null ? null : $this->deep($amounts, 'lineNetAmount');
            $vat = $amounts === null ? null : $this->deep($amounts, 'lineVatAmount');
            $gross = $amounts === null ? null : ($this->deep($amounts, 'lineGrossAmountNormal') ?? $this->deep($amounts, 'lineGrossAmountSimplified'));
            $description = $this->child($line, 'lineDescription');

            $lines[] = new IncomingInvoiceLineData(
                $number !== null && ctype_digit($number) ? (int) $number : $position + 1,
                mb_substr($description ?? '', 0, 512),
                $this->decimal($this->child($line, 'quantity')),
                $this->limited($this->child($line, 'unitOfMeasureOwn') ?? $this->child($line, 'unitOfMeasure'), 32),
                $basisPoints,
                $label,
                $this->minor($net, $currency),
                $this->minor($vat, $currency),
                $this->minor($this->gross($gross, $net, $vat), $currency),
            );
        }

        return $lines;
    }

    /**
     * @return list<IncomingVatSummaryData>
     */
    private function summaries(SimpleXMLElement $document, string $currency): array
    {
        $summaries = [];

        foreach ($document->xpath('//*[local-name()="summaryByVatRate"]') ?: [] as $summary) {
            [$basisPoints, $label] = $this->rate($this->node($summary, './*[local-name()="vatRate"]'));
            $net = $this->deep($summary, 'vatRateNetAmount');
            $vat = $this->deep($summary, 'vatRateVatAmount');
            $gross = $this->deep($summary, 'vatRateGrossAmount');

            $summaries[] = new IncomingVatSummaryData(
                $basisPoints,
                $label,
                $this->minor($net, $currency),
                $this->minor($vat, $currency),
                $this->minor($this->gross($gross, $net, $vat), $currency),
            );
        }

        return $summaries;
    }

    /**
     * @return array{0: int|null, 1: string|null}
     */
    private function rate(?SimpleXMLElement $rate): array
    {
        if ($rate === null) {
            return [null, null];
        }

        $percentage = $this->child($rate, 'vatPercentage');

        if ($percentage !== null && preg_match('/^\d(?:\.\d{1,4})?$/D', $percentage) === 1) {
            return [(int) round((float) $percentage * 10000), null];
        }

        foreach (['vatContent' => 'content', 'vatExemption' => 'exemption', 'vatOutOfScope' => 'out_of_scope', 'vatDomesticReverseCharge' => 'reverse_charge', 'marginSchemeIndicator' => 'margin_scheme', 'vatAmountMismatch' => 'amount_mismatch', 'noVatCharge' => 'no_charge'] as $element => $label) {
            if ($rate->xpath('./*[local-name()="'.$element.'"]') ?: false) {
                return [null, $label];
            }
        }

        return [null, null];
    }

    private function gross(?string $gross, ?string $net, ?string $vat): ?string
    {
        if ($gross !== null || $net === null || $vat === null) {
            return $gross;
        }

        $pattern = '/^-?\d+(?:\.(\d+))?$/D';

        if (preg_match($pattern, $net, $netParts) !== 1 || preg_match($pattern, $vat, $vatParts) !== 1) {
            throw new IncomingInvoiceUnreadable('amount_invalid');
        }

        /** @var numeric-string $left */
        $left = $net;
        /** @var numeric-string $right */
        $right = $vat;

        return bcadd($left, $right, max(strlen($netParts[1] ?? ''), strlen($vatParts[1] ?? '')));
    }

    private function minor(?string $amount, string $currency): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        try {
            return Money::ofMajor($amount, $currency, RoundingRule::HalfUp)->minorAmount();
        } catch (InvalidArgumentException) {
            throw new IncomingInvoiceUnreadable('amount_invalid');
        }
    }

    private function decimal(?string $value): ?string
    {
        return $value !== null && preg_match('/^-?\d{1,14}(?:\.\d{1,6})?$/D', $value) === 1 ? $value : null;
    }

    private function date(?string $value): ?string
    {
        return $value !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1 ? $value : null;
    }

    private function limited(?string $value, int $limit): ?string
    {
        return $value === null || $value === '' ? null : mb_substr($value, 0, $limit);
    }

    private function node(SimpleXMLElement $parent, string $path): ?SimpleXMLElement
    {
        $nodes = $parent->xpath($path);

        if (! is_array($nodes) || $nodes === []) {
            return null;
        }

        return $nodes[0];
    }

    private function child(SimpleXMLElement $parent, string $name): ?string
    {
        $node = $this->node($parent, './*[local-name()="'.$name.'"]');

        return $node === null ? null : trim((string) $node);
    }

    private function deep(SimpleXMLElement $parent, string $name): ?string
    {
        $node = $this->node($parent, './/*[local-name()="'.$name.'"]');

        return $node === null ? null : trim((string) $node);
    }

    private function first(SimpleXMLElement $document, string $name): ?string
    {
        $node = $this->node($document, '//*[local-name()="'.$name.'"]');

        return $node === null ? null : trim((string) $node);
    }
}

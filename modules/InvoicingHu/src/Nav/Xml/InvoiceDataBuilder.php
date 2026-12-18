<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav\Xml;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLine;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLineOperation;
use FountainTrade\Invoicing\Contracts\Country\DocumentBuyer;
use FountainTrade\Invoicing\Contracts\Country\DocumentCorrection;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingHu\Profile\HungarianInvoiceProfile;
use FountainTrade\InvoicingHu\Profile\HungarianTaxNumber;
use XMLWriter;

final readonly class InvoiceDataBuilder
{
    public const string NAMESPACE = 'http://schemas.nav.gov.hu/OSA/3.0/data';

    public const string BASE_NAMESPACE = 'http://schemas.nav.gov.hu/OSA/3.0/base';

    public const string EXEMPTION_CASE = 'AAM';

    public const string EXEMPTION_REASON = 'Alanyi adómentes';

    public const int MAX_XML_BYTES = 7340032;

    public const int MIN_LINE_BYTES = 500;

    public const int MAX_LINES = 14680;

    private const array PAYMENT_METHODS = [
        'transfer' => 'TRANSFER',
        'cash' => 'CASH',
        'card' => 'CARD',
        'voucher' => 'VOUCHER',
        'other' => 'OTHER',
    ];

    private const array UNITS = [
        'db' => 'PIECE',
        'darab' => 'PIECE',
        'pcs' => 'PIECE',
        'piece' => 'PIECE',
        'kg' => 'KILOGRAM',
        't' => 'TON',
        'kwh' => 'KWH',
        'nap' => 'DAY',
        'day' => 'DAY',
        'óra' => 'HOUR',
        'hour' => 'HOUR',
        'perc' => 'MINUTE',
        'minute' => 'MINUTE',
        'hónap' => 'MONTH',
        'month' => 'MONTH',
        'l' => 'LITER',
        'liter' => 'LITER',
        'km' => 'KILOMETER',
        'm3' => 'CUBIC_METER',
        'm³' => 'CUBIC_METER',
        'm' => 'METER',
        'fm' => 'LINEAR_METER',
        'karton' => 'CARTON',
        'csomag' => 'PACK',
        'pack' => 'PACK',
    ];

    private const string POSTAL_CODE = '/^[A-Z0-9][A-Z0-9\s\-]{1,8}[A-Z0-9]$/';

    private const string BANK_ACCOUNT = '/^(?:[0-9]{8}-[0-9]{8}-[0-9]{8}|[0-9]{8}-[0-9]{8}|[A-Z]{2}[0-9]{2}[0-9A-Za-z]{11,30})$/';

    private const string QUANTITY = '/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,10})?$/';

    private const string SIGNED_QUANTITY = '/^-?(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,10})?$/';

    public function __construct(private HungarianInvoiceProfile $profile) {}

    /**
     * @throws InvoiceDataUnbuildable
     */
    public function build(DocumentDraft $draft, string $documentNumber, bool $includePrivateBuyerData = false): string
    {
        return $this->render($draft, $documentNumber, null, null, $includePrivateBuyerData);
    }

    /**
     * @throws InvoiceDataUnbuildable
     */
    public function buildCorrection(DocumentDraft $draft, string $documentNumber, string $originalDocumentNumber, DocumentCorrection $correction, bool $includePrivateBuyerData = false): string
    {
        return $this->render($draft, $documentNumber, $originalDocumentNumber, $correction, $includePrivateBuyerData);
    }

    /**
     * @throws InvoiceDataUnbuildable
     */
    private function render(DocumentDraft $draft, string $documentNumber, ?string $originalDocumentNumber, ?DocumentCorrection $correction, bool $includePrivateBuyerData): string
    {
        $violations = $this->profile->validateIssued($draft);

        if ($violations !== []) {
            throw InvoiceDataUnbuildable::because(array_map(
                static fn (ProfileViolation $violation): string => $violation->field.': '.$violation->code,
                $violations,
            ));
        }

        if (count($correction === null ? $draft->lines : $correction->lines) > self::MAX_LINES) {
            throw InvoiceDataUnbuildable::because(['lines: too_many']);
        }

        $problems = $correction === null ? $this->invariantProblems($draft) : $this->correctionProblems($draft, $correction);
        $amounts = NavAmounts::for($draft, $correction === null ? $draft->lines : array_map(static fn (CorrectionLine $entry): InvoiceLineData => $entry->line, $correction->lines));

        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->setIndent(false);
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElementNs(null, 'InvoiceData', self::NAMESPACE);
        $writer->writeAttribute('xmlns:base', self::BASE_NAMESPACE);
        $writer->writeElement('invoiceNumber', $this->text($documentNumber, 50, 'invoice_number', $problems));
        $writer->writeElement('invoiceIssueDate', $this->date($draft->invoiceDate, 'invoice_date', $problems));
        $writer->writeElement('completenessIndicator', 'false');
        $writer->startElement('invoiceMain');
        $writer->startElement('invoice');

        if ($correction !== null) {
            $writer->startElement('invoiceReference');
            $writer->writeElement('originalInvoiceNumber', $this->text((string) $originalDocumentNumber, 50, 'original_invoice_number', $problems));
            $writer->writeElement('modifyWithoutMaster', 'false');
            $writer->writeElement('modificationIndex', (string) $correction->modificationIndex);
            $writer->endElement();
        }

        $writer->startElement('invoiceHead');
        $this->supplier($writer, $draft->seller, $problems);
        $this->customer($writer, $draft->buyer, $includePrivateBuyerData, $problems);
        $this->detail($writer, $draft, $amounts, $problems);
        $writer->endElement();

        if ($correction === null) {
            $this->lines($writer, $draft, $amounts, $problems);
            $this->summary($writer, $amounts, $draft->vatSummary, $draft->netTotal, $draft->vatTotal, $draft->grossTotal);
        } else {
            $this->correctionLines($writer, $correction, $amounts, $problems);
            [$summary, $net, $vat, $gross] = $this->correctionTotals($correction);
            $this->summary($writer, $amounts, $summary, $net, $vat, $gross);
        }

        $writer->endElement();
        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();

        $xml = $writer->outputMemory();

        if (strlen($xml) > self::MAX_XML_BYTES) {
            $problems[] = 'xml: too_large';
        }

        if ($problems !== []) {
            throw InvoiceDataUnbuildable::because($problems);
        }

        return $xml;
    }

    /**
     * @return list<string>
     */
    private function invariantProblems(DocumentDraft $draft): array
    {
        $problems = [];

        if ($draft->type !== InvoiceType::Normal) {
            $problems[] = 'type: invoice_type_not_supported';
        }

        $expected = [];
        $net = 0;
        $vat = 0;
        $gross = 0;

        foreach ($draft->lines as $index => $line) {
            $prefix = 'lines.'.($index + 1);

            if ($line->netTotal + $line->vatTotal !== $line->grossTotal) {
                $problems[] = $prefix.': amounts_do_not_add_up';
            }

            $quantity = $this->quantity($line);

            if ($quantity === null) {
                $problems[] = $prefix.'.quantity: invalid';
            } elseif ($this->roundedNet($quantity, $line->unitPriceNet) !== (string) $line->netTotal) {
                $problems[] = $prefix.': net_does_not_match_quantity_and_unit_price';
            }

            $key = $line->vatRateBasisPoints.'|'.$line->vatRateCode;
            $current = $expected[$key] ?? [0, 0, 0];
            $expected[$key] = [$current[0] + $line->netTotal, $current[1] + $line->vatTotal, $current[2] + $line->grossTotal];
            $net += $line->netTotal;
            $vat += $line->vatTotal;
            $gross += $line->grossTotal;
        }

        $actual = [];

        foreach ($draft->vatSummary as $summary) {
            $actual[$summary->vatRateBasisPoints.'|'.$summary->vatRateCode] = [$summary->netTotal, $summary->vatTotal, $summary->grossTotal];
        }

        ksort($expected);
        ksort($actual);

        if ($expected !== $actual || count($actual) !== count($draft->vatSummary)) {
            $problems[] = 'vat_summary: does_not_match_lines';
        }

        if ([$net, $vat, $gross] !== [$draft->netTotal, $draft->vatTotal, $draft->grossTotal]) {
            $problems[] = 'totals: do_not_match_lines';
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function correctionProblems(DocumentDraft $draft, DocumentCorrection $correction): array
    {
        $problems = [];

        if ($draft->type === InvoiceType::Normal) {
            $problems[] = 'type: invoice_type_not_supported';
        }

        if ($correction->modificationIndex < 1) {
            $problems[] = 'modification_index: invalid';
        }

        if ($correction->lines === []) {
            $problems[] = 'correction.lines: required';
        }

        $previous = 0;

        foreach ($correction->lines as $entry) {
            $prefix = 'correction.'.$entry->number;

            if ($entry->number <= $previous) {
                $problems[] = $prefix.': line_number_not_increasing';
            }

            $previous = $entry->number;

            if ($entry->referenceNumber < 1) {
                $problems[] = $prefix.': reference_invalid';
            }

            if ($entry->operation === CorrectionLineOperation::Create && $entry->referenceNumber !== $entry->number) {
                $problems[] = $prefix.': created_line_reference_mismatch';
            }

            if ($entry->line->netTotal + $entry->line->vatTotal !== $entry->line->grossTotal) {
                $problems[] = $prefix.': amounts_do_not_add_up';
            }
        }

        return $problems;
    }

    /**
     * @return array{list<VatSummaryLine>, int, int, int}
     */
    private function correctionTotals(DocumentCorrection $correction): array
    {
        $groups = [];
        $net = 0;
        $vat = 0;
        $gross = 0;

        foreach ($correction->lines as $entry) {
            $line = $entry->line;
            $key = $line->vatRateBasisPoints.'|'.$line->vatRateCode;
            $current = $groups[$key] ?? new VatSummaryLine($line->vatRateBasisPoints, $line->vatRateCode, 0, 0, 0);
            $groups[$key] = new VatSummaryLine(
                $current->vatRateBasisPoints,
                $current->vatRateCode,
                $current->netTotal + $line->netTotal,
                $current->vatTotal + $line->vatTotal,
                $current->grossTotal + $line->grossTotal,
            );
            $net += $line->netTotal;
            $vat += $line->vatTotal;
            $gross += $line->grossTotal;
        }

        ksort($groups);

        return [array_values($groups), $net, $vat, $gross];
    }

    /**
     * @param  list<string>  $problems
     */
    private function supplier(XMLWriter $writer, InvoiceSellerSnapshot $seller, array &$problems): void
    {
        $writer->startElement('supplierInfo');
        $this->taxNumber($writer, 'supplierTaxNumber', (string) $seller->taxNumber, 'seller.tax_number', $problems);
        $writer->writeElement('supplierName', $this->text($seller->legalName, 512, 'seller.legal_name', $problems));

        $writer->startElement('supplierAddress');
        $streetType = NavText::clean((string) $seller->streetType);

        if ($streetType !== '') {
            $writer->startElement('base:detailedAddress');
            $this->addressHead($writer, $seller->countryCode, $seller->postalCode, $seller->city, 'seller', $problems);
            $writer->writeElement('base:streetName', $this->text($seller->streetName, 255, 'seller.street_name', $problems));
            $writer->writeElement('base:publicPlaceCategory', $this->text($streetType, 50, 'seller.street_type', $problems));
            $number = NavText::clean((string) $seller->houseNumber);

            if ($number !== '') {
                $writer->writeElement('base:number', $this->text($number, 50, 'seller.house_number', $problems));
            }

            $writer->endElement();
        } else {
            $writer->startElement('base:simpleAddress');
            $this->addressHead($writer, $seller->countryCode, $seller->postalCode, $seller->city, 'seller', $problems);
            $writer->writeElement('base:additionalAddressDetail', $this->text($seller->streetName.' '.$seller->houseNumber, 255, 'seller.street_name', $problems));
            $writer->endElement();
        }

        $writer->endElement();

        $account = $this->bankAccount($seller);

        if ($account !== null) {
            $writer->writeElement('supplierBankAccountNumber', $account);
        }

        $writer->endElement();
    }

    /**
     * @param  list<string>  $problems
     */
    private function customer(XMLWriter $writer, DocumentBuyer $buyer, bool $includePrivateBuyerData, array &$problems): void
    {
        $writer->startElement('customerInfo');

        if ($buyer->taxpayerStatus === BuyerTaxpayerStatus::PrivatePerson) {
            $writer->writeElement('customerVatStatus', 'PRIVATE_PERSON');

            if ($includePrivateBuyerData) {
                $writer->writeElement('customerName', $this->text($buyer->name, 512, 'buyer.name', $problems));
                $this->customerAddress($writer, $buyer, $problems);
            }

            $writer->endElement();

            return;
        }

        if ($buyer->taxpayerStatus !== BuyerTaxpayerStatus::DomesticTaxpayer) {
            $problems[] = 'buyer.taxpayer_status: buyer_status_not_supported';
            $writer->endElement();

            return;
        }

        $writer->writeElement('customerVatStatus', 'DOMESTIC');
        $writer->startElement('customerVatData');
        $this->taxNumber($writer, 'customerTaxNumber', (string) $buyer->taxNumber, 'buyer.tax_number', $problems);
        $writer->endElement();
        $writer->writeElement('customerName', $this->text($buyer->name, 512, 'buyer.name', $problems));
        $this->customerAddress($writer, $buyer, $problems);
        $writer->endElement();
    }

    /**
     * @param  list<string>  $problems
     */
    private function customerAddress(XMLWriter $writer, DocumentBuyer $buyer, array &$problems): void
    {
        $writer->startElement('customerAddress');
        $writer->startElement('base:simpleAddress');
        $this->addressHead($writer, $buyer->countryCode, (string) $buyer->postalCode, (string) $buyer->city, 'buyer', $problems);
        $line = NavText::clean((string) $buyer->addressLine);
        $writer->writeElement('base:additionalAddressDetail', $this->text($line !== '' ? $line : trim((string) $buyer->street.' '.(string) $buyer->houseNumber), 255, 'buyer.address', $problems));
        $writer->endElement();
        $writer->endElement();
    }

    /**
     * @param  list<string>  $problems
     */
    private function detail(XMLWriter $writer, DocumentDraft $draft, NavAmounts $amounts, array &$problems): void
    {
        $writer->startElement('invoiceDetail');
        $writer->writeElement('invoiceCategory', 'NORMAL');
        $writer->writeElement('invoiceDeliveryDate', $this->date($draft->fulfillmentDate, 'fulfillment_date', $problems));
        $writer->writeElement('currencyCode', $draft->currencyCode);
        $writer->writeElement('exchangeRate', $amounts->rate());

        $method = self::PAYMENT_METHODS[strtolower(trim((string) $draft->paymentMethod))] ?? null;

        if ($method === null) {
            $problems[] = 'payment_method: payment_method_not_supported';
        } else {
            $writer->writeElement('paymentMethod', $method);
        }

        if ($draft->dueDate !== null) {
            $writer->writeElement('paymentDate', $this->date($draft->dueDate, 'due_date', $problems));
        }

        $appearance = match ($draft->appearance) {
            InvoiceAppearance::Electronic => 'ELECTRONIC',
            InvoiceAppearance::Paper => 'PAPER',
            null => null,
        };

        if ($appearance === null) {
            $problems[] = 'appearance: required';
        } else {
            $writer->writeElement('invoiceAppearance', $appearance);
        }

        $writer->endElement();
    }

    /**
     * @param  list<string>  $problems
     */
    private function lines(XMLWriter $writer, DocumentDraft $draft, NavAmounts $amounts, array &$problems): void
    {
        $writer->startElement('invoiceLines');
        $writer->writeElement('mergedItemIndicator', 'false');

        foreach ($draft->lines as $index => $line) {
            $this->line($writer, $line, $index, $amounts, $problems);
        }

        $writer->endElement();
    }

    /**
     * @param  list<string>  $problems
     */
    private function line(XMLWriter $writer, InvoiceLineData $line, int $index, NavAmounts $amounts, array &$problems): void
    {
        $number = $index + 1;
        $prefix = 'lines.'.$number;

        $writer->startElement('line');
        $writer->writeElement('lineNumber', (string) $number);
        $writer->writeElement('lineExpressionIndicator', 'true');
        $writer->writeElement('lineDescription', $this->text($line->description, 512, $prefix.'.description', $problems));
        $writer->writeElement('quantity', (string) $this->quantity($line));
        $this->unit($writer, (string) $line->unit, $prefix, $problems);
        $writer->writeElement('unitPrice', $amounts->price($line->unitPriceNet));
        $writer->writeElement('unitPriceHUF', $amounts->taxPrice($line->unitPriceNet));
        $this->lineAmounts($writer, $line, $index, $amounts);
        $writer->endElement();
    }

    /**
     * @param  list<string>  $problems
     */
    private function correctionLines(XMLWriter $writer, DocumentCorrection $correction, NavAmounts $amounts, array &$problems): void
    {
        $writer->startElement('invoiceLines');
        $writer->writeElement('mergedItemIndicator', 'false');

        foreach ($correction->lines as $position => $entry) {
            $this->correctionLine($writer, $entry, $position, $amounts, $problems);
        }

        $writer->endElement();
    }

    /**
     * @param  list<string>  $problems
     */
    private function correctionLine(XMLWriter $writer, CorrectionLine $entry, int $index, NavAmounts $amounts, array &$problems): void
    {
        $position = $index + 1;
        $line = $entry->line;
        $prefix = 'correction.'.$entry->number;
        $quantity = $this->signedQuantity($line);
        $expressed = $quantity !== null && $this->roundedNet($quantity, $line->unitPriceNet) === (string) $line->netTotal;

        $writer->startElement('line');
        $writer->writeElement('lineNumber', (string) $position);
        $writer->startElement('lineModificationReference');
        $writer->writeElement('lineNumberReference', (string) $entry->number);
        $writer->writeElement('lineOperation', 'CREATE');
        $writer->endElement();
        $writer->writeElement('lineExpressionIndicator', $expressed ? 'true' : 'false');
        $writer->writeElement('lineDescription', $this->text($line->description, 512, $prefix.'.description', $problems));

        if ($expressed) {
            $writer->writeElement('quantity', (string) $quantity);
            $this->unit($writer, (string) $line->unit, $prefix, $problems);
            $writer->writeElement('unitPrice', $amounts->price($line->unitPriceNet));
            $writer->writeElement('unitPriceHUF', $amounts->taxPrice($line->unitPriceNet));
        }

        $this->lineAmounts($writer, $line, $index, $amounts);
        $writer->endElement();
    }

    private function lineAmounts(XMLWriter $writer, InvoiceLineData $line, int $index, NavAmounts $amounts): void
    {
        $huf = $amounts->line($index, $line);
        $writer->startElement('lineAmountsNormal');
        $writer->startElement('lineNetAmountData');
        $writer->writeElement('lineNetAmount', $amounts->currency($line->netTotal));
        $writer->writeElement('lineNetAmountHUF', $amounts->tax($huf->net));
        $writer->endElement();
        $this->vatRate($writer, 'lineVatRate', $line->vatRateBasisPoints, (string) $line->vatRateCode);
        $writer->startElement('lineVatData');
        $writer->writeElement('lineVatAmount', $amounts->currency($line->vatTotal));
        $writer->writeElement('lineVatAmountHUF', $amounts->tax($huf->vat));
        $writer->endElement();
        $writer->startElement('lineGrossAmountData');
        $writer->writeElement('lineGrossAmountNormal', $amounts->currency($line->grossTotal));
        $writer->writeElement('lineGrossAmountNormalHUF', $amounts->tax($huf->gross));
        $writer->endElement();
        $writer->endElement();
    }

    /**
     * @return numeric-string|null
     */
    private function quantity(InvoiceLineData $line): ?string
    {
        $quantity = str_replace(',', '.', trim($line->quantity));

        if (preg_match(self::QUANTITY, $quantity) !== 1 || ! is_numeric($quantity) || bccomp($quantity, '0', 10) <= 0) {
            return null;
        }

        return $quantity;
    }

    /**
     * @return numeric-string|null
     */
    private function signedQuantity(InvoiceLineData $line): ?string
    {
        $quantity = str_replace(',', '.', trim($line->quantity));

        if (preg_match(self::SIGNED_QUANTITY, $quantity) !== 1 || ! is_numeric($quantity) || bccomp($quantity, '0', 10) === 0) {
            return null;
        }

        return $quantity;
    }

    /**
     * @param  numeric-string  $quantity
     */
    private function roundedNet(string $quantity, int $unitPrice): string
    {
        $product = bcmul($quantity, (string) $unitPrice, 10);
        $negative = bccomp($product, '0', 10) < 0;
        $rounded = bcadd($negative ? bcmul($product, '-1', 10) : $product, '0.5', 0);

        return $negative && $rounded !== '0' ? '-'.$rounded : $rounded;
    }

    /**
     * @param  list<string>  $problems
     */
    private function unit(XMLWriter $writer, string $unit, string $prefix, array &$problems): void
    {
        $clean = $this->text($unit, 50, $prefix.'.unit', $problems);
        $known = self::UNITS[mb_strtolower($clean)] ?? null;

        if ($known !== null) {
            $writer->writeElement('unitOfMeasure', $known);

            return;
        }

        $writer->writeElement('unitOfMeasure', 'OWN');
        $writer->writeElement('unitOfMeasureOwn', $clean);
    }

    /**
     * @param  list<VatSummaryLine>  $vatSummary
     */
    private function summary(XMLWriter $writer, NavAmounts $amounts, array $vatSummary, int $netTotal, int $vatTotal, int $grossTotal): void
    {
        $writer->startElement('invoiceSummary');
        $writer->startElement('summaryNormal');

        foreach ($vatSummary as $summary) {
            $huf = $amounts->summary($summary->vatRateBasisPoints, $summary->vatRateCode, $summary->netTotal, $summary->vatTotal);
            $writer->startElement('summaryByVatRate');
            $this->vatRate($writer, 'vatRate', $summary->vatRateBasisPoints, (string) $summary->vatRateCode);
            $writer->startElement('vatRateNetData');
            $writer->writeElement('vatRateNetAmount', $amounts->currency($summary->netTotal));
            $writer->writeElement('vatRateNetAmountHUF', $amounts->tax($huf->net));
            $writer->endElement();
            $writer->startElement('vatRateVatData');
            $writer->writeElement('vatRateVatAmount', $amounts->currency($summary->vatTotal));
            $writer->writeElement('vatRateVatAmountHUF', $amounts->tax($huf->vat));
            $writer->endElement();
            $writer->startElement('vatRateGrossData');
            $writer->writeElement('vatRateGrossAmount', $amounts->currency($summary->grossTotal));
            $writer->writeElement('vatRateGrossAmountHUF', $amounts->tax($huf->gross));
            $writer->endElement();
            $writer->endElement();
        }

        $total = $amounts->total($netTotal, $vatTotal);
        $writer->writeElement('invoiceNetAmount', $amounts->currency($netTotal));
        $writer->writeElement('invoiceNetAmountHUF', $amounts->tax($total->net));
        $writer->writeElement('invoiceVatAmount', $amounts->currency($vatTotal));
        $writer->writeElement('invoiceVatAmountHUF', $amounts->tax($total->vat));
        $writer->endElement();
        $writer->startElement('summaryGrossData');
        $writer->writeElement('invoiceGrossAmount', $amounts->currency($grossTotal));
        $writer->writeElement('invoiceGrossAmountHUF', $amounts->tax($total->gross));
        $writer->endElement();
        $writer->endElement();
    }

    private function vatRate(XMLWriter $writer, string $element, int $basisPoints, string $code): void
    {
        $writer->startElement($element);

        if ($code === HungarianInvoiceProfile::EXEMPT_CODE) {
            $writer->startElement('vatExemption');
            $writer->writeElement('case', self::EXEMPTION_CASE);
            $writer->writeElement('reason', self::EXEMPTION_REASON);
            $writer->endElement();
        } else {
            $writer->writeElement('vatPercentage', sprintf('%d.%04d', intdiv($basisPoints, 10000), $basisPoints % 10000));
        }

        $writer->endElement();
    }

    /**
     * @param  list<string>  $problems
     */
    private function taxNumber(XMLWriter $writer, string $element, string $taxNumber, string $field, array &$problems): void
    {
        $normalized = HungarianTaxNumber::normalize($taxNumber);

        if ($normalized === null) {
            $problems[] = $field.': invalid';

            return;
        }

        [$taxpayerId, $vatCode, $countyCode] = explode('-', $normalized);
        $writer->startElement($element);
        $writer->writeElement('base:taxpayerId', $taxpayerId);
        $writer->writeElement('base:vatCode', $vatCode);
        $writer->writeElement('base:countyCode', $countyCode);
        $writer->endElement();
    }

    /**
     * @param  list<string>  $problems
     */
    private function addressHead(XMLWriter $writer, string $country, string $postalCode, string $city, string $party, array &$problems): void
    {
        $postal = NavText::clean($postalCode);

        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            $problems[] = $party.'.country_code: invalid';
        }

        if (preg_match(self::POSTAL_CODE, $postal) !== 1) {
            $problems[] = $party.'.postal_code: invalid';
        }

        $writer->writeElement('base:countryCode', $country);
        $writer->writeElement('base:postalCode', $postal);
        $writer->writeElement('base:city', $this->text($city, 255, $party.'.city', $problems));
    }

    private function bankAccount(InvoiceSellerSnapshot $seller): ?string
    {
        foreach ([$seller->bankAccount, $seller->iban] as $candidate) {
            $account = strtoupper((string) preg_replace('/\s+/', '', (string) $candidate));

            if ($account !== '' && preg_match(self::BANK_ACCOUNT, $account) === 1) {
                return $account;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $problems
     */
    private function text(string $value, int $maxLength, string $field, array &$problems): string
    {
        $clean = NavText::clean($value);

        if ($clean === '') {
            $problems[] = $field.': required';
        } elseif (mb_strlen($clean) > $maxLength) {
            $problems[] = $field.': too_long';
        }

        return $clean;
    }

    /**
     * @param  list<string>  $problems
     */
    private function date(?CarbonImmutable $date, string $field, array &$problems): string
    {
        if ($date === null || $date->year < 2010) {
            $problems[] = $field.': invalid';

            return '';
        }

        return $date->format('Y-m-d');
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Services;

use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingBillingo\Providers\UnsupportedInvoiceData;

final readonly class BillingoDocumentMapper
{
    private const array VAT_CODES = [
        '0%', '1%', '10%', '11%', '12%', '13%', '13,5%', '14%', '15%', '16%', '17%', '18%', '19%',
        '2%', '20%', '21%', '22%', '23%', '24%', '25%', '25,5%', '26%', '27%', '3%', '4%', '5%',
        '5,5%', '6%', '7%', '7,7%', '8%', '8,1%', '9%', '9,5%', 'AAM', 'AM', 'EU', 'EUK', 'F.AFA',
        'FAD', 'K.AFA', 'MAA', 'TAM', 'ÁKK', 'ÁTHK',
    ];

    public function __construct(private BillingoTenantMappingDirectory $mappings) {}

    /** @return array<string, mixed> */
    public function map(InvoiceData $invoice, string $operationKey): array
    {
        return $this->build($invoice, $operationKey, false);
    }

    public function validateDraft(InvoiceData $invoice): void
    {
        $this->build($invoice, 'preflight-validation-key-0001', true);
    }

    /** @return array<string, mixed> */
    private function build(InvoiceData $invoice, string $operationKey, bool $preflight): array
    {
        $missing = [];

        $allowedStatuses = $preflight ? [InvoiceStatus::Draft] : [InvoiceStatus::Uncertain];

        if ($invoice->type !== InvoiceType::Normal || ! in_array($invoice->status, $allowedStatuses, true)) {
            $missing[] = 'invoice_operation';
        }

        if ($preflight ? ! in_array($invoice->providerCode, [null, 'billingo'], true) : $invoice->providerCode !== 'billingo') {
            $missing[] = 'provider_code';
        }

        if (preg_match('/^[A-Za-z0-9._:-]{16,128}$/D', $operationKey) !== 1) {
            $missing[] = 'operation_key';
        }

        if ($invoice->currencyCode !== 'HUF') {
            $missing[] = 'exchange_rate_source';
        }

        if ($invoice->netTotal < 0 || $invoice->vatTotal < 0 || $invoice->grossTotal < 0) {
            $missing[] = 'invoice_totals';
        }

        if (
            $invoice->buyerName === ''
            || $invoice->buyerCountryCode === ''
            || $invoice->buyerPostalCode === null
            || $invoice->buyerCity === null
            || $invoice->buyerAddressLine === null
            || $invoice->seller === null
            || $invoice->seller->taxNumber === null
        ) {
            $missing[] = 'buyer_or_seller_snapshot';
        }

        if ($invoice->invoiceDate === null || $invoice->fulfillmentDate === null || $invoice->dueDate === null || $invoice->languageCode === null) {
            $missing[] = 'invoice_dates_or_language';
        }

        $paymentMethod = match ($invoice->paymentMethod) {
            'transfer' => 'wire_transfer',
            'cash' => 'cash',
            'card' => 'bankcard',
            default => null,
        };

        if ($paymentMethod === null) {
            $missing[] = 'payment_method';
        }

        if (! in_array($invoice->languageCode, ['de', 'en', 'fr', 'hr', 'hu', 'it', 'ro', 'sk', 'us'], true)) {
            $missing[] = 'language';
        }

        if ($invoice->lines === []) {
            $missing[] = 'invoice_lines';
        }

        $netTotal = 0;
        $vatTotal = 0;
        $grossTotal = 0;

        foreach ($invoice->lines as $line) {
            $netTotal += $line->netTotal;
            $vatTotal += $line->vatTotal;
            $grossTotal += $line->grossTotal;

            if ($line->unit === null || trim($line->unit) === '') {
                $missing[] = 'line_unit';
            }

            if ($line->vatRateCode === null || $line->vatTreatment === VatTreatment::Unclassified) {
                $missing[] = 'line_tax_treatment';
            }

            if ($line->unitPriceNet < 0 || $line->netTotal < 0 || $line->vatTotal < 0 || $line->grossTotal < 0) {
                $missing[] = 'line_amounts';
            }

            if (
                preg_match('/^(?:0|[1-9]\d{0,8})(?:\.\d{1,3})?$/D', $line->quantity) !== 1
                || (float) $line->quantity <= 0
                || $line->netTotal !== Money::ofMinor($line->unitPriceNet, $invoice->currencyCode)->multipliedBy($line->quantity)->minorAmount()
                || $line->netTotal + $line->vatTotal !== $line->grossTotal
            ) {
                $missing[] = 'line_quantity_or_totals';
            }
        }

        if ($netTotal !== $invoice->netTotal || $vatTotal !== $invoice->vatTotal || $grossTotal !== $invoice->grossTotal) {
            $missing[] = 'invoice_totals';
        }

        if ($missing !== []) {
            throw new UnsupportedInvoiceData(array_values(array_unique($missing)));
        }

        $settings = $this->mappings->settings();
        $blockId = $settings?->invoice_block_id;
        $bankAccountId = $settings?->seller_bank_account_id;
        $partnerId = $this->mappings->partnerIdFor($invoice);

        if ($blockId === null || $bankAccountId === null) {
            $missing[] = 'block_id_or_bank_account_id';
        }

        if ($partnerId === null) {
            $missing[] = 'partner_id';
        }

        $items = [];

        foreach ($invoice->lines as $line) {
            $vatCode = $line->vatRateCode === null
                ? null
                : $this->mappings->vatCodeFor($line->vatRateCode, $line->vatRateBasisPoints);

            if ($vatCode === null || ! in_array($vatCode, self::VAT_CODES, true)) {
                $missing[] = 'billingo_vat_code';

                continue;
            }

            $items[] = [
                'name' => $line->description,
                'unit_price' => (float) Money::ofMinor($line->unitPriceNet, $invoice->currencyCode)->majorAmount(),
                'unit_price_type' => 'net',
                'quantity' => (float) $line->quantity,
                'unit' => $line->unit ?? throw new UnsupportedInvoiceData(['line_unit']),
                'vat' => $vatCode,
            ];
        }

        if ($missing !== []) {
            throw new UnsupportedInvoiceData(array_values(array_unique($missing)));
        }

        if ($blockId === null || $bankAccountId === null || $partnerId === null) {
            throw new UnsupportedInvoiceData(['provider_mapping']);
        }

        return [
            'vendor_id' => $this->mappings->vendorIdFor($invoice->tenantId, $operationKey),
            'partner_id' => (int) $partnerId,
            'block_id' => (int) $blockId,
            'bank_account_id' => (int) $bankAccountId,
            'type' => 'invoice',
            'fulfillment_date' => ($invoice->fulfillmentDate ?? throw new UnsupportedInvoiceData(['fulfillment_date']))->toDateString(),
            'due_date' => ($invoice->dueDate ?? throw new UnsupportedInvoiceData(['due_date']))->toDateString(),
            'payment_method' => $paymentMethod,
            'language' => $invoice->languageCode ?? throw new UnsupportedInvoiceData(['language']),
            'currency' => $invoice->currencyCode,
            'electronic' => false,
            'settings' => ['should_send_email' => false],
            'items' => $items,
            'comment' => $invoice->note ?? '',
        ];
    }
}

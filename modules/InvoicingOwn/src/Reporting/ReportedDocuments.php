<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\Country\DocumentBuyer;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\DocumentExchangeRate;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnDocumentFile;
use JsonException;
use Throwable;

final readonly class ReportedDocuments
{
    public function __construct(private CorrectionLineMapper $corrections) {}

    /**
     * @throws UnreadableDocument
     */
    public function for(OwnDocument $document): ?IssuedDocumentData
    {
        $file = OwnDocumentFile::query()->where('tenant_id', $document->tenant_id)->where('document_id', $document->id)->first();

        if ($file === null) {
            return null;
        }

        return $this->assemble($document, $file);
    }

    /**
     * @throws UnreadableDocument
     */
    public function forAudit(OwnDocument $document): IssuedDocumentData
    {
        return $this->assemble($document, null);
    }

    /**
     * @throws UnreadableDocument
     */
    private function assemble(OwnDocument $document, ?OwnDocumentFile $file): IssuedDocumentData
    {
        $original = $document->original_document_id === null
            ? null
            : OwnDocument::query()->where('tenant_id', $document->tenant_id)->whereKey($document->original_document_id)->first();

        if ($document->original_document_id !== null && $original === null) {
            throw new UnreadableDocument('The original document of the corrective document is missing.');
        }

        try {
            $draft = $this->draft($document, $original);
        } catch (Throwable $failure) {
            throw new UnreadableDocument('The own document payload cannot be read as a document draft.', 0, $failure);
        }

        $correction = $original === null ? null : $this->corrections->for($document, $original);

        return new IssuedDocumentData(
            document: $draft,
            documentNumber: $document->document_number,
            issuedAt: $document->issued_at,
            profileVersion: $document->profile_version,
            payloadSha256: $document->payload_sha256,
            originalDocumentNumber: $original?->document_number,
            pdfSha256: $file?->sha256,
            pdfSha3512: $file?->sha3_512,
            correction: $correction,
        );
    }

    /**
     * @throws JsonException
     */
    private function draft(OwnDocument $document, ?OwnDocument $original): DocumentDraft
    {
        /** @var array<string, mixed> $payload */
        $payload = json_decode($document->payload, true, 64, JSON_THROW_ON_ERROR);
        /** @var array<string, string|int|null> $seller */
        $seller = $payload['seller'];
        /** @var array<string, string|null> $buyer */
        $buyer = $payload['buyer'];
        /** @var list<array<string, mixed>> $lines */
        $lines = $payload['lines'];
        /** @var list<array<string, mixed>> $summary */
        $summary = $payload['vat_summary'];
        /** @var array<string, string|null> $dates */
        $dates = $payload['dates'];

        return new DocumentDraft(
            tenantId: $document->tenant_id,
            type: InvoiceType::from((string) $payload['type']),
            seller: InvoiceSellerSnapshot::fromArray($seller),
            buyer: new DocumentBuyer(
                name: (string) $buyer['name'],
                taxNumber: $buyer['tax_number'],
                euVatNumber: $buyer['eu_vat_number'],
                taxpayerStatus: $buyer['taxpayer_status'] === null ? null : BuyerTaxpayerStatus::from($buyer['taxpayer_status']),
                countryCode: (string) $buyer['country'],
                postalCode: $buyer['postal_code'],
                city: $buyer['city'],
                addressLine: $buyer['address_line'],
                street: $buyer['street'],
                houseNumber: $buyer['house_number'],
            ),
            currencyCode: $document->currency_code,
            exchangeRate: isset($payload['exchange_rate']) && is_array($payload['exchange_rate'])
                ? new DocumentExchangeRate((string) $payload['exchange_rate']['rate'], (string) $payload['exchange_rate']['source'], CarbonImmutable::parse((string) $payload['exchange_rate']['date']))
                : null,
            netTotal: $document->net_total,
            vatTotal: $document->tax_total,
            grossTotal: $document->gross_total,
            lines: array_map(static fn (array $line, int $index): InvoiceLineData => new InvoiceLineData(
                id: $index + 1,
                description: (string) $line['description'],
                quantity: (string) $line['quantity'],
                unitPriceNet: (int) $line['unit_price_net'],
                vatRateBasisPoints: (int) $line['vat_rate_bp'],
                netTotal: (int) $line['net'],
                vatTotal: (int) $line['tax'],
                grossTotal: (int) $line['gross'],
                unit: $line['unit'] === null ? null : (string) $line['unit'],
                vatRateCode: $line['vat_rate_code'] === null ? null : (string) $line['vat_rate_code'],
                vatTreatment: VatTreatment::tryFrom((string) $line['vat_treatment']) ?? VatTreatment::Unclassified,
            ), $lines, array_keys($lines)),
            vatSummary: array_map(static fn (array $line): VatSummaryLine => new VatSummaryLine(
                (int) $line['vat_rate_bp'],
                $line['vat_rate_code'] === null ? null : (string) $line['vat_rate_code'],
                (int) $line['net'],
                (int) $line['tax'],
                (int) $line['gross'],
            ), $summary),
            invoiceDate: CarbonImmutable::parse($document->invoice_date->toDateString()),
            fulfillmentDate: $dates['fulfillment'] === null ? null : CarbonImmutable::parse($dates['fulfillment']),
            dueDate: $dates['due'] === null ? null : CarbonImmutable::parse($dates['due']),
            paymentMethod: $payload['payment_method'] === null ? null : (string) $payload['payment_method'],
            languageCode: $payload['language'] === null ? null : (string) $payload['language'],
            appearance: InvoiceAppearance::from((string) $payload['appearance']),
            cashAccounting: (bool) $payload['cash_accounting'],
            originalInvoiceId: $original?->invoice_id,
            note: $payload['note'] === null ? null : (string) $payload['note'],
        );
    }
}

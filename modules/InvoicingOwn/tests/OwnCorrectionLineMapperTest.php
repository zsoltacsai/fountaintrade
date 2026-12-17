<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLine;
use FountainTrade\Invoicing\Contracts\Country\DocumentCorrection;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Reporting\CorrectionLineMapper;
use FountainTrade\InvoicingOwn\Reporting\ReportedDocuments;
use FountainTrade\InvoicingOwn\Reporting\UnreadableDocument;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OwnCorrectionLineMapperTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    public function test_a_storno_negates_every_original_line_with_a_continued_numbering(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'map-orig-1');
        $this->issueStorno($tenantId, $original, 'map-storno-1');

        $correction = $this->mapped('storno');

        $this->assertSame(1, $correction->modificationIndex);
        $this->assertSame([
            [4, 1, 'modify', '-1', -5, -2, -7],
            [5, 2, 'modify', '-1', -5, -1, -6],
            [6, 3, 'modify', '-1', -5, -1, -6],
        ], $this->rows($correction->lines));
    }

    public function test_a_modification_carries_only_the_difference_of_the_changed_line(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'map-orig-2');

        $this->modify($tenantId, $original, 'map-mod-1', $this->lines(quantity: '2', net: 10, tax: 3, gross: 13), [20, 6, 26]);

        $correction = $this->mapped('modification');

        $this->assertSame(1, $correction->modificationIndex);
        $this->assertSame([[4, 2, 'modify', '1', 5, 2, 7]], $this->rows($correction->lines));
    }

    public function test_the_second_modification_continues_after_the_lines_of_the_first_and_refers_to_the_original_line(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'map-orig-3');
        $this->modify($tenantId, $original, 'map-mod-a', $this->lines(quantity: '2', net: 10, tax: 3, gross: 13), [20, 6, 26]);
        $first = $this->latestOf($tenantId, $original, InvoiceType::Modification);

        $this->modify($tenantId, $first, 'map-mod-b', $this->lines(quantity: '3', net: 15, tax: 4, gross: 19), [25, 7, 32]);

        $correction = $this->mapped('modification', 2);

        $this->assertSame(2, $correction->modificationIndex);
        $this->assertSame([[5, 2, 'modify', '1', 5, 1, 6]], $this->rows($correction->lines));
    }

    public function test_a_storno_after_modifications_negates_the_latest_state_and_refers_to_the_original_lines(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'map-orig-4');
        $this->modify($tenantId, $original, 'map-mod-c', $this->lines(quantity: '2', net: 10, tax: 3, gross: 13), [20, 6, 26]);
        $first = $this->latestOf($tenantId, $original, InvoiceType::Modification);
        $negated = [
            $this->line(1, 'Line one', '1', -5, -2, -7),
            $this->line(2, 'Line two', '2', -10, -3, -13),
            $this->line(3, 'Line three', '1', -5, -1, -6),
        ];

        $this->correct($tenantId, $first, InvoiceType::Storno, $negated, [-20, -6, -26], 'map-storno-2');

        $correction = $this->mapped('storno', 2);

        $this->assertSame(2, $correction->modificationIndex);
        $this->assertSame([
            [5, 1, 'modify', '-1', -5, -2, -7],
            [6, 2, 'modify', '-2', -10, -3, -13],
            [7, 3, 'modify', '-1', -5, -1, -6],
        ], $this->rows($correction->lines));
    }

    public function test_an_added_line_is_created_under_its_own_number_and_later_changes_refer_to_that_number(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'map-orig-5');
        $four = $this->line(4, 'Line four', '1', 5, 1, 6);
        $this->modify($tenantId, $original, 'map-mod-d', [...$this->lines(), $four], [20, 5, 25]);

        $this->assertSame([[4, 4, 'create', '1', 5, 1, 6]], $this->rows($this->mapped('modification')->lines));

        $first = $this->latestOf($tenantId, $original, InvoiceType::Modification);
        $this->modify($tenantId, $first, 'map-mod-e', [...$this->lines(), $this->line(4, 'Line four', '2', 10, 3, 13)], [25, 7, 32]);

        $this->assertSame([[5, 4, 'modify', '1', 5, 2, 7]], $this->rows($this->mapped('modification', 2)->lines));
    }

    public function test_a_removed_line_is_taken_back_with_opposite_signs(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'map-orig-6');

        $this->modify($tenantId, $original, 'map-mod-f', array_slice($this->lines(), 0, 2), [10, 3, 13]);

        $this->assertSame([[4, 3, 'modify', '-1', -5, -1, -6]], $this->rows($this->mapped('modification')->lines));
    }

    public function test_a_changed_vat_rate_takes_the_old_line_back_and_creates_a_new_one(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'map-orig-7');
        $unchanged = $this->lines();
        $lines = [$unchanged[0], $this->line(2, 'Line two', '1', 5, 0, 5, 500, 'HU_REDUCED_5'), $unchanged[2]];

        $this->modify($tenantId, $original, 'map-mod-g', $lines, [15, 3, 18]);

        $this->assertSame([
            [4, 2, 'modify', '-1', -5, -1, -6],
            [5, 5, 'create', '1', 5, 0, 5],
        ], $this->rows($this->mapped('modification')->lines));
    }

    public function test_a_document_that_is_not_part_of_the_chain_of_the_given_original_cannot_be_mapped(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'map-orig-8');
        $this->issueStorno($tenantId, $original, 'map-storno-3');
        $mapper = $this->app->make(CorrectionLineMapper::class);
        $storno = OwnDocument::query()->where('type', 'storno')->sole();
        $root = OwnDocument::query()->where('type', 'normal')->sole();

        $refused = 0;

        foreach ([$storno, $root] as $document) {
            try {
                $mapper->for($document, $document);
            } catch (UnreadableDocument) {
                $refused++;
            }
        }

        $this->assertSame(2, $refused);
    }

    public function test_the_reader_attaches_the_correction_to_corrective_documents_only(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'map-orig-9');
        $this->issueStorno($tenantId, $original, 'map-storno-4');
        $reader = $this->app->make(ReportedDocuments::class);

        $normal = $reader->for(OwnDocument::query()->where('type', 'normal')->sole());
        $storno = $reader->for(OwnDocument::query()->where('type', 'storno')->sole());

        $correction = $storno?->correction;

        $this->assertNull($normal?->correction);
        $this->assertNotNull($correction);
        $this->assertSame(1, $correction->modificationIndex);
        $this->assertSame($normal?->documentNumber, $storno?->originalDocumentNumber);
    }

    private function mapped(string $type, int $index = 1): DocumentCorrection
    {
        $document = OwnDocument::query()->where('type', $type)->where('modification_index', $index)->sole();
        $root = OwnDocument::query()->whereKey($document->original_document_id)->sole();

        return $this->app->make(CorrectionLineMapper::class)->for($document, $root);
    }

    /**
     * @param  list<CorrectionLine>  $lines
     * @return list<array{int, int, string, string, int, int, int}>
     */
    private function rows(array $lines): array
    {
        return array_map(static fn (CorrectionLine $entry): array => [
            $entry->number,
            $entry->referenceNumber,
            $entry->operation->value,
            $entry->line->quantity,
            $entry->line->netTotal,
            $entry->line->vatTotal,
            $entry->line->grossTotal,
        ], $lines);
    }

    private function line(int $id, string $description, string $quantity, int $net, int $tax, int $gross, int $basisPoints = 2700, string $code = 'HU_STANDARD'): InvoiceLineData
    {
        return new InvoiceLineData($id, $description, $quantity, 5, $basisPoints, $net, $tax, $gross, 'db', $code, VatTreatment::Standard);
    }

    /**
     * @return list<InvoiceLineData>
     */
    private function lines(string $quantity = '1', int $net = 5, int $tax = 1, int $gross = 6): array
    {
        return [
            $this->line(1, 'Line one', '1', 5, 2, 7),
            $this->line(2, 'Line two', $quantity, $net, $tax, $gross),
            $this->line(3, 'Line three', '1', 5, 1, 6),
        ];
    }

    /**
     * @param  list<InvoiceLineData>  $lines
     * @param  array{int, int, int}  $totals
     */
    private function modify(int $tenantId, InvoiceData $base, string $key, array $lines, array $totals): void
    {
        $this->correct($tenantId, $base, InvoiceType::Modification, $lines, $totals, $key);
    }

    /**
     * @param  list<InvoiceLineData>  $lines
     * @param  array{int, int, int}  $totals
     */
    private function correct(int $tenantId, InvoiceData $base, InvoiceType $type, array $lines, array $totals, string $key): void
    {
        $invoiceId = $this->insertInvoiceRow($tenantId, $key);
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId, lines: $lines, netTotal: $totals[0], vatTotal: $totals[1], grossTotal: $totals[2], type: $type, originalInvoiceId: $base->id);
        $credentials = new InvoiceProviderCredentials('own', []);

        if ($type === InvoiceType::Storno) {
            $this->ownProvider()->requestStorno($invoice, $base, $credentials, $key);

            return;
        }

        $this->ownProvider()->requestModification($invoice, $base, $credentials, $key);
    }

    private function latestOf(int $tenantId, InvoiceData $original, InvoiceType $type): InvoiceData
    {
        $latest = OwnDocument::query()->where('type', $type->value)->orderByDesc('modification_index')->firstOrFail();

        return $this->invoiceData(id: $latest->invoice_id, tenantId: $tenantId, status: InvoiceStatus::Issued, type: $type, originalInvoiceId: $original->id);
    }
}

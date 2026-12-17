<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Reporting;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLine;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLineOperation;
use FountainTrade\Invoicing\Contracts\Country\DocumentCorrection;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSent;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSentReason;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcomeKind;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Models\NavTransactionItem;
use FountainTrade\InvoicingHu\Reporting\NavInvoiceReporter;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use FountainTrade\InvoicingHu\Tests\Concerns\ValidatesNavXml;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class NavInvoiceReporterCorrectionTest extends TestCase
{
    use BuildsHungarianDrafts;
    use PreparesNavKeys;
    use RefreshDatabase;
    use ValidatesNavXml;

    public function test_a_storno_is_submitted_with_the_storno_operation_and_a_schema_valid_reference(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();

        $receipt = $this->reporter()->submit($this->storno($tenantId));
        $outcome = $this->reporter()->check($receipt);

        $this->assertSame(TaxReportOutcomeKind::Accepted, $outcome->kind);
        $item = NavTransactionItem::query()->sole();
        $this->assertSame('STORNO', $item->invoice_operation);
        $this->assertSame('FT-2026/00002', $item->invoice_number);
        $sent = array_values($fake->transactions)[0]['items'][0];
        $this->assertSame('STORNO', $sent['operation']);
        $this->assertValidInvoiceData($sent['content']);
        $xpath = $this->xpath($sent['content']);
        $this->assertSame('FT-2026/00001', $xpath->evaluate('string(//d:invoiceReference/d:originalInvoiceNumber)'));
        $this->assertSame('1', $xpath->evaluate('string(//d:invoiceReference/d:modificationIndex)'));
        $this->assertSame('1', $xpath->evaluate('string(//d:line/d:lineNumber)'));
        $this->assertSame('2', $xpath->evaluate('string(//d:line/d:lineModificationReference/d:lineNumberReference)'));
        $this->assertSame('CREATE', $xpath->evaluate('string(//d:line/d:lineModificationReference/d:lineOperation)'));

        foreach ($fake->requests as $request) {
            $this->assertValidNavXml($request['body']);
        }
    }

    public function test_a_modification_is_submitted_with_the_modify_operation_and_its_own_index(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();

        $this->reporter()->submit($this->modification($tenantId, 2));

        $item = NavTransactionItem::query()->sole();
        $this->assertSame('MODIFY', $item->invoice_operation);
        $sent = array_values($fake->transactions)[0]['items'][0];
        $this->assertSame('MODIFY', $sent['operation']);
        $this->assertValidInvoiceData($sent['content']);
        $this->assertSame('2', $this->xpath($sent['content'])->evaluate('string(//d:invoiceReference/d:modificationIndex)'));
    }

    public function test_a_chain_line_number_that_already_exists_is_aborted_by_the_authority(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = new IssuedDocumentData($this->draft(['tenantId' => $tenantId]), 'FT-2026/00001', CarbonImmutable::parse('2026-12-14'), '1.0.0', hash('sha256', 'payload'), null, hash('sha256', 'pdf'), hash('sha3-512', 'pdf'));
        $this->assertSame(TaxReportOutcomeKind::Accepted, $this->reporter()->check($this->reporter()->submit($original))->kind);

        $reused = $this->reporter()->submit($this->corrective($tenantId, InvoiceType::Storno, $this->correction(1, 2)));

        $this->assertSame(TaxReportOutcomeKind::Rejected, $this->reporter()->check($reused)->kind);

        $continued = $this->reporter()->submit($this->corrective($tenantId, InvoiceType::Storno, $this->correction(1, 3), 'FT-2026/00003'));

        $this->assertSame(TaxReportOutcomeKind::Accepted, $this->reporter()->check($continued)->kind);
    }

    public function test_a_second_correction_cannot_reuse_the_chain_numbers_of_the_first(): void
    {
        [$tenantId] = $this->reportingTenant();

        $first = $this->reporter()->submit($this->corrective($tenantId, InvoiceType::Modification, $this->correction(1, 2)));
        $this->assertSame(TaxReportOutcomeKind::Accepted, $this->reporter()->check($first)->kind);

        $second = $this->reporter()->submit($this->corrective($tenantId, InvoiceType::Modification, $this->correction(2, 2), 'FT-2026/00003'));

        $this->assertSame(TaxReportOutcomeKind::Rejected, $this->reporter()->check($second)->kind);
    }

    public function test_a_corrective_document_without_its_correction_data_or_original_waits_and_sends_nothing(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $withoutCorrection = new IssuedDocumentData($this->draft(['tenantId' => $tenantId, 'type' => InvoiceType::Storno, 'originalInvoiceId' => 5]), 'FT-2026/00002', CarbonImmutable::parse('2026-12-14'), '1.0.0', hash('sha256', 'payload'), 'FT-2026/00001', hash('sha256', 'pdf'), hash('sha3-512', 'pdf'));
        $withoutOriginal = new IssuedDocumentData($this->draft(['tenantId' => $tenantId, 'type' => InvoiceType::Storno, 'originalInvoiceId' => 5]), 'FT-2026/00002', CarbonImmutable::parse('2026-12-14'), '1.0.0', hash('sha256', 'payload'), null, hash('sha256', 'pdf'), hash('sha3-512', 'pdf'), $this->correction(1));

        foreach ([$withoutCorrection, $withoutOriginal] as $document) {
            try {
                $this->reporter()->submit($document);
                $this->fail('The report must not be sent.');
            } catch (TaxReportNotSent $notSent) {
                $this->assertSame(TaxReportNotSentReason::RetryLater, $notSent->reason);
                $this->assertSame('operation_not_supported', $notSent->reasonCode);
            }
        }

        $this->assertSame([], $fake->requests);
    }

    public function test_a_corrective_document_the_builder_cannot_express_is_rejected_without_a_request(): void
    {
        [$tenantId, $fake] = $this->reportingTenant();
        $document = new IssuedDocumentData(
            $this->draft(['tenantId' => $tenantId, 'type' => InvoiceType::Storno, 'originalInvoiceId' => 5]),
            'FT-2026/00002',
            CarbonImmutable::parse('2026-12-14'),
            '1.0.0',
            hash('sha256', 'payload'),
            'FT-2026/00001',
            hash('sha256', 'pdf'),
            hash('sha3-512', 'pdf'),
            new DocumentCorrection(1, []),
        );

        try {
            $this->reporter()->submit($document);
            $this->fail('The report must not be sent.');
        } catch (TaxReportNotSent $notSent) {
            $this->assertSame(TaxReportNotSentReason::Rejected, $notSent->reason);
            $this->assertSame('xml_unbuildable', $notSent->reasonCode);
        }

        $this->assertSame([], $fake->requests);
    }

    private function storno(int $tenantId): IssuedDocumentData
    {
        return $this->corrective($tenantId, InvoiceType::Storno, $this->correction(1));
    }

    private function modification(int $tenantId, int $index): IssuedDocumentData
    {
        return $this->corrective($tenantId, InvoiceType::Modification, $this->correction($index));
    }

    private function correction(int $index, int $chainNumber = 2): DocumentCorrection
    {
        return new DocumentCorrection($index, [
            new CorrectionLine($chainNumber, 1, CorrectionLineOperation::Modify, new InvoiceLineData($chainNumber, 'Consulting', '-1', 1000, 2700, -1000, -270, -1270, 'db', 'standard', VatTreatment::Standard)),
        ]);
    }

    private function corrective(int $tenantId, InvoiceType $type, DocumentCorrection $correction, string $number = 'FT-2026/00002'): IssuedDocumentData
    {
        return new IssuedDocumentData(
            $this->draft([
                'tenantId' => $tenantId,
                'type' => $type,
                'originalInvoiceId' => 5,
                'lines' => [new InvoiceLineData(1, 'Consulting', '1', 1000, 2700, -1000, -270, -1270, 'db', 'standard', VatTreatment::Standard)],
                'netTotal' => -1000,
                'vatTotal' => -270,
                'grossTotal' => -1270,
                'vatSummary' => [new VatSummaryLine(2700, 'standard', -1000, -270, -1270)],
            ]),
            $number,
            CarbonImmutable::parse('2026-12-14'),
            '1.0.0',
            hash('sha256', 'payload'),
            'FT-2026/00001',
            hash('sha256', 'pdf'),
            hash('sha3-512', 'pdf'),
            $correction,
        );
    }

    /**
     * @return array{0: int, 1: FakeNavOnlineInvoice, 2: User}
     */
    private function reportingTenant(): array
    {
        [$tenantId, $owner] = $this->navTenant(flag: true, entitled: true);
        $fake = $this->fakeNav();
        Storage::fake('s3');
        $this->app->make(NavTechnicalUserSettingsDirectory::class)->save($this->navValues(), NavEnvironment::Test);

        return [$tenantId, $fake, $owner];
    }

    private function reporter(): NavInvoiceReporter
    {
        $this->app->forgetInstance(NavInvoiceReporter::class);

        return $this->app->make(NavInvoiceReporter::class);
    }
}

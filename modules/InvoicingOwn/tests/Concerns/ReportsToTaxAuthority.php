<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Reporting\TaxReportProcessor;
use FountainTrade\InvoicingOwn\Tests\Fakes\ScriptedTaxAuthorityReporter;
use FountainTrade\InvoicingOwn\Tests\Fakes\StubCountryProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

trait ReportsToTaxAuthority
{
    use PreparesOwnInvoicer;

    /**
     * @return array{0: int, 1: ScriptedTaxAuthorityReporter, 2: User}
     */
    protected function reportingTenant(?ScriptedTaxAuthorityReporter $reporter = null): array
    {
        Queue::fake();
        $reporter ??= new ScriptedTaxAuthorityReporter;
        [$tenantId, $owner] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);

        return [$tenantId, $reporter, $owner];
    }

    protected function issueInvoice(int $tenantId, string $key): InvoiceData
    {
        $invoiceId = $this->insertInvoiceRow($tenantId, $key);
        $this->ownProvider()->issue($this->invoiceData(id: $invoiceId, tenantId: $tenantId), new InvoiceProviderCredentials('own', []), $key);

        return $this->invoiceData(id: $invoiceId, tenantId: $tenantId, status: InvoiceStatus::Issued);
    }

    protected function issueStorno(int $tenantId, InvoiceData $original, string $key): void
    {
        $invoiceId = $this->insertInvoiceRow($tenantId, $key);
        $lines = [
            new InvoiceLineData(1, 'Line one', '1', 5, 2700, -5, -2, -7, 'db', 'HU_STANDARD', VatTreatment::Standard),
            new InvoiceLineData(2, 'Line two', '1', 5, 2700, -5, -1, -6, 'db', 'HU_STANDARD', VatTreatment::Standard),
            new InvoiceLineData(3, 'Line three', '1', 5, 2700, -5, -1, -6, 'db', 'HU_STANDARD', VatTreatment::Standard),
        ];
        $storno = $this->invoiceData(id: $invoiceId, tenantId: $tenantId, lines: $lines, netTotal: -15, vatTotal: -4, grossTotal: -19, type: InvoiceType::Storno, originalInvoiceId: $original->id);

        $this->ownProvider()->requestStorno($storno, $original, new InvoiceProviderCredentials('own', []), $key);
    }

    protected function ownProvider(): OwnInvoiceProvider
    {
        $this->app->forgetInstance(OwnInvoiceProvider::class);

        return $this->app->make(OwnInvoiceProvider::class);
    }

    protected function taxReport(int $index = 0): OwnTaxReport
    {
        return OwnTaxReport::query()->orderBy('id')->get()->values()->get($index) ?? $this->fail('No tax report at position '.$index.'.');
    }

    protected function processReport(OwnTaxReport $report): OwnTaxReport
    {
        $this->app->make(TaxReportProcessor::class)->process($report->id);

        return $report->refresh();
    }

    protected function makeDue(OwnTaxReport $report): void
    {
        DB::table('invoicing_own_tax_reports')->where('id', $report->id)->update(['next_attempt_at' => now()->subSecond()]);
    }
}

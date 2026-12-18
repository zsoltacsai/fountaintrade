<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\InvoicingOwn\Branding\BrandingManager;
use FountainTrade\InvoicingOwn\Branding\BrandingRefused;
use FountainTrade\InvoicingOwn\Console\PruneOwnPdfStaging;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Numbering\NumberingRefused;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderer;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Providers\OwnIssuanceGate;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use FountainTrade\InvoicingOwn\Tests\Fakes\SpyPdfRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class OwnReviewFixesTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_a_document_at_the_maximum_invoice_amount_is_stored_without_truncation(): void
    {
        [$tenantId] = $this->readyTenant();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'big-1');
        $line = new InvoiceLineData(1, 'Big line', '1', 700000000000, 2700, 700000000000, 189000000000, 889000000000, 'db', 'HU_STANDARD', VatTreatment::Standard);
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId, lines: [$line], netTotal: 700000000000, vatTotal: 189000000000, grossTotal: 889000000000);

        $result = $this->provider()->issue($invoice, $this->credentials(), 'big-1');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $document = OwnDocument::query()->sole();
        $this->assertSame(700000000000, (int) $document->net_total);
        $this->assertSame(189000000000, (int) $document->tax_total);
        $this->assertSame(889000000000, (int) $document->gross_total);
        $this->assertSame(889000000000, (int) DB::table('invoicing_own_documents')->value('gross_minor'));
        $this->assertNull(DB::table('invoicing_own_documents')->value('gross_total'));
    }

    public function test_a_second_document_cannot_be_written_for_the_same_invoice(): void
    {
        [$tenantId] = $this->readyTenant();
        $invoiceId = $this->insertInvoiceRow($tenantId, 'dup-1');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);
        $this->provider()->issue($invoice, $this->credentials(), 'dup-1');

        try {
            $this->provider()->issue($invoice, $this->credentials(), 'dup-2');
            $this->fail('A second document for the same invoice must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('invoice_already_documented', $rejected->reason);
        }

        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertSame(2, $this->openSeriesRow()->next_sequence);
    }

    public function test_the_series_and_the_branding_need_the_flag_the_package_and_the_permission(): void
    {
        [$tenantId, $owner] = $this->readyTenant();
        $series = $this->app->make(OwnSeriesManager::class);
        $branding = $this->app->make(BrandingManager::class);
        $stranger = User::factory()->create();

        $this->assertNumberingRefused('not_authorized', fn () => $series->openSeries($stranger->id, 'AB', null, (int) CarbonImmutable::now('Europe/Budapest')->format('Y'), null));
        $this->assertBrandingRefused('not_authorized', fn () => $branding->updateTexts($stranger->id, 'x', InvoiceAppearance::Paper));
        $this->assertBrandingRefused('not_authorized', fn () => $branding->removeLogo($stranger->id));

        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantId, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantId);

        $this->assertNumberingRefused('package_not_entitled', fn () => $series->openSeries($owner->id, 'AB', null, (int) CarbonImmutable::now('Europe/Budapest')->format('Y'), null));
        $this->assertBrandingRefused('package_not_entitled', fn () => $branding->removeLogo($owner->id));

        $entitlements->enableModuleForTenant($tenantId, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantId);
        $this->disableFeature('invoicing-own.provider');

        $this->assertNumberingRefused('feature_disabled', fn () => $series->openSeries($owner->id, 'AB', null, (int) CarbonImmutable::now('Europe/Budapest')->format('Y'), null));
        $this->assertBrandingRefused('feature_disabled', fn () => $branding->removeLogo($owner->id));
    }

    public function test_the_general_invoicing_package_alone_does_not_open_the_own_issuance(): void
    {
        [$tenantId] = $this->readyTenant();
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantId, 'invoicing-own');
        $entitlements->forget($tenantId);

        $this->assertTrue($entitlements->hasModule('invoicing'));

        try {
            $this->provider()->issue($this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'only-general'), tenantId: $tenantId), $this->credentials(), 'only-general');
            $this->fail('The issuance must be refused.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('package_not_entitled', $rejected->reason);
        }
    }

    public function test_the_pdf_fetch_never_renders_and_returns_nothing_without_a_stored_file(): void
    {
        [$tenantId] = $this->readyTenant();
        $spy = $this->useRenderer(new SpyPdfRenderer(failing: true));
        $this->provider()->issue($this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'fetch-1'), tenantId: $tenantId), $this->credentials(), 'fetch-1');
        $rendersAtIssue = $spy->renders;
        $document = OwnDocument::query()->sole();

        $this->assertNull($this->provider()->fetchPdf((string) $document->id, $this->credentials()));
        $this->assertSame($rendersAtIssue, $spy->renders);
    }

    public function test_the_staging_cleaner_removes_only_old_staged_files_of_stored_documents(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->provider()->issue($this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'stage-1'), tenantId: $tenantId), $this->credentials(), 'stage-1');
        $this->useRenderer(new SpyPdfRenderer(failing: true));
        $this->provider()->issue($this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'stage-2'), tenantId: $tenantId), $this->credentials(), 'stage-2');
        [$stored, $unstored] = OwnDocument::query()->orderBy('id')->pluck('id')->all();
        $disk = Storage::disk((string) config('invoicing-own.pdf.staging_disk'));
        $storedPath = sprintf('own-pdf-staging/%d/%d-0123456789ab.stage', $tenantId, $stored);
        $unstoredPath = sprintf('own-pdf-staging/%d/%d-0123456789ab.stage', $tenantId, $unstored);
        $disk->put($storedPath, 'x');
        $disk->put($unstoredPath, 'x');

        $this->travel(48)->hours();
        $this->assertSame(0, Artisan::call(PruneOwnPdfStaging::NAME));

        $this->assertFalse($disk->exists($storedPath));
        $this->assertTrue($disk->exists($unstoredPath));
    }

    private function useRenderer(SpyPdfRenderer $renderer): SpyPdfRenderer
    {
        $this->app->instance(PdfRenderer::class, $renderer);
        $this->app->forgetInstance(IssueOwnDocument::class);
        $this->app->forgetInstance(OwnInvoiceProvider::class);

        return $renderer;
    }

    private function provider(): OwnInvoiceProvider
    {
        $this->app->forgetInstance(OwnInvoiceProvider::class);

        return $this->app->make(OwnInvoiceProvider::class);
    }

    private function credentials(): InvoiceProviderCredentials
    {
        return new InvoiceProviderCredentials('own', []);
    }

    private function assertNumberingRefused(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The call must be refused with '.$reason.'.');
        } catch (NumberingRefused $refused) {
            $this->assertSame($reason, $refused->reason);
        }
    }

    private function assertBrandingRefused(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The call must be refused with '.$reason.'.');
        } catch (BrandingRefused $refused) {
            $this->assertSame($reason, $refused->reason);
        }
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\InvoicingOwn\Branding\BrandingManager;
use FountainTrade\InvoicingOwn\Console\CompleteOwnPdfs;
use FountainTrade\InvoicingOwn\Console\VerifyOwnDocuments;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnDocumentFile;
use FountainTrade\InvoicingOwn\Pdf\OwnDocumentPdf;
use FountainTrade\InvoicingOwn\Pdf\OwnPdfStaging;
use FountainTrade\InvoicingOwn\Pdf\PdfCompletion;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderer;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use FountainTrade\InvoicingOwn\Tests\Fakes\FlakyPdfStore;
use FountainTrade\InvoicingOwn\Tests\Fakes\SpyPdfRenderer;
use FountainTrade\InvoicingOwn\Tests\Support\PdfText;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class OwnPdfCompletionTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_the_issued_document_has_a_stored_pdf_with_the_mandatory_fields_and_recorded_render_versions(): void
    {
        [$tenantId] = $this->readyTenant();
        $result = $this->issue($tenantId, 'pdf-key-1');

        $document = OwnDocument::query()->sole();
        $file = OwnDocumentFile::query()->sole();
        $bytes = $this->provider()->fetchPdf((string) $result->providerInvoiceId, $this->credentials());

        $this->assertNotNull($bytes);
        $this->assertSame('dompdf', $document->renderer);
        $this->assertSame($document->renderer, $file->renderer);
        $this->assertSame($document->renderer_version, $file->renderer_version);
        $this->assertSame('1.0.0', $document->template_version);
        $this->assertSame('electronic', $document->appearance);
        $this->assertSame(hash('sha256', $bytes), $file->sha256);
        $this->assertSame(hash('sha3-512', $bytes), $file->sha3_512);
        $this->assertSame(strlen($bytes), $file->bytes);

        $text = PdfText::extract($bytes);

        foreach (['Stub számla', $document->document_number, 'Invoice Store Ltd.', '12345678-2-42', 'Test Buyer', 'Line one', 'Line three', 'Stub kötelező jogi szöveg', 'Elektronikus számla', 'Oldal 1 / 1'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_the_pdf_goes_to_the_d28_prefix_of_the_core_archive(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->issue($tenantId, 'pdf-key-d28');

        $document = OwnDocument::query()->sole();
        $file = OwnDocumentFile::query()->sole();
        Storage::disk('s3')->assertExists(sprintf('tenants/%d/invoices/%d/%s.pdf', $tenantId, $document->invoice_id, $file->sha256));
        $this->assertSame(
            sprintf('tenants/%d/invoices/%d/%s.pdf', $tenantId, $document->invoice_id, $file->sha256),
            DB::table('invoicing_invoices')->where('id', $document->invoice_id)->value('pdf_path'),
        );
    }

    public function test_fetching_twice_returns_identical_bytes_and_the_renderer_does_not_run_again(): void
    {
        [$tenantId] = $this->readyTenant();
        $spy = $this->useRenderer(new SpyPdfRenderer);
        $result = $this->issue($tenantId, 'pdf-key-2');

        $first = $this->provider()->fetchPdf((string) $result->providerInvoiceId, $this->credentials());
        $second = $this->provider()->fetchPdf((string) $result->providerInvoiceId, $this->credentials());

        $this->assertNotNull($first);
        $this->assertSame($first, $second);
        $this->assertSame(1, $spy->renders);
    }

    public function test_a_render_failure_leaves_the_document_without_a_pdf_and_reconcile_completes_it_without_a_new_number(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->useRenderer(new SpyPdfRenderer(failing: true));
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-3');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);

        $issued = $this->provider()->issue($invoice, $this->credentials(), 'pdf-key-3');

        $this->assertSame(InvoiceStatus::Issued, $issued->status);
        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertSame(0, OwnDocumentFile::query()->count());
        $this->assertSame(2, $this->openSeriesRow()->next_sequence);

        $document = OwnDocument::query()->sole();
        $this->assertNull($this->provider()->fetchPdf((string) $document->id, $this->credentials()));

        $working = $this->useRenderer(new SpyPdfRenderer);
        $result = $this->provider()->reconcile($invoice, $this->credentials(), 'pdf-key-3');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame($document->document_number, $result->invoiceNumber);
        $this->assertSame(1, $working->renders);
        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertSame(1, OwnDocumentFile::query()->count());
        $this->assertSame(2, $this->openSeriesRow()->next_sequence);
        $this->assertNotNull($this->provider()->fetchPdf((string) $document->id, $this->credentials()));
    }

    public function test_the_completion_works_from_the_closed_payload_and_not_from_later_settings(): void
    {
        [$tenantId, $owner] = $this->readyTenant();
        $branding = $this->app->make(BrandingManager::class);
        $branding->updateTexts($owner->id, 'Régi lábléc szöveg', InvoiceAppearance::Paper);
        $this->useRenderer(new SpyPdfRenderer(failing: true));
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-4');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);

        $this->provider()->issue($invoice, $this->credentials(), 'pdf-key-4');

        $branding->updateTexts($owner->id, 'Új lábléc szöveg', InvoiceAppearance::Electronic);
        DB::table('invoicing_invoices')->where('id', $invoiceId)->update(['buyer_name' => 'Changed Buyer']);
        $this->useRenderer(new SpyPdfRenderer);
        $this->provider()->reconcile($invoice, $this->credentials(), 'pdf-key-4');

        $document = OwnDocument::query()->sole();
        $text = PdfText::extract((string) $this->provider()->fetchPdf((string) $document->id, $this->credentials()));

        $this->assertSame('paper', $document->appearance);
        $this->assertStringContainsString('Régi lábléc szöveg', $text);
        $this->assertStringContainsString('Papír alapú számla', $text);
        $this->assertStringContainsString('Test Buyer', $text);
        $this->assertStringNotContainsString('Új lábléc szöveg', $text);
        $this->assertStringNotContainsString('Changed Buyer', $text);
    }

    public function test_a_different_renderer_version_holds_the_pdf_back_and_raises_an_alert(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->useRenderer(new SpyPdfRenderer(failing: true, versionOverride: '0.0.1-recorded'));
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-5');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);

        $this->provider()->issue($invoice, $this->credentials(), 'pdf-key-5');

        $running = $this->useRenderer(new SpyPdfRenderer);
        $log = Log::spy();

        $held = $this->provider()->reconcile($invoice, $this->credentials(), 'pdf-key-5');

        $this->assertSame(InvoiceStatus::Issued, $held->status);

        $this->assertSame(0, $running->renders);
        $this->assertSame(0, OwnDocumentFile::query()->count());
        $log->shouldHaveReceived('critical')->withArgs(static fn (string $message): bool => $message === 'invoicing-own.pdf.renderer_mismatch')->once();
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.pdf.renderer_mismatch')->count());

        $document = OwnDocument::query()->sole();
        $this->assertSame(1, Artisan::call(CompleteOwnPdfs::NAME, ['--document' => (string) $document->id]));
        $this->assertSame(0, OwnDocumentFile::query()->count());
        $this->assertSame(2, Artisan::call(CompleteOwnPdfs::NAME, ['--document' => (string) $document->id, '--approve-renderer-change' => true]));

        $this->assertSame(0, Artisan::call(CompleteOwnPdfs::NAME, ['--document' => (string) $document->id, '--approve-renderer-change' => true, '--reason' => 'Operator approved the dompdf upgrade']));
        $file = OwnDocumentFile::query()->sole();
        $this->assertSame($running->version(), $file->renderer_version);
        $this->assertSame('0.0.1-recorded', $document->refresh()->renderer_version);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.pdf.renderer_change_approved')->count());
    }

    public function test_an_existing_file_row_is_never_rendered_again(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->issue($tenantId, 'pdf-key-6');
        $document = OwnDocument::query()->sole();
        $spy = $this->useRenderer(new SpyPdfRenderer);

        $completion = $this->app->make(OwnDocumentPdf::class)->complete($document->id);

        $this->assertSame(PdfCompletion::AlreadyStored, $completion);
        $this->assertSame(0, $spy->renders);
        $this->assertSame(1, OwnDocumentFile::query()->count());
    }

    public function test_the_completion_locks_the_document_row_but_never_the_not_yet_existing_file_row(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->useRenderer(new SpyPdfRenderer(failing: true));
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-lock');
        $this->provider()->issue($this->invoiceData(id: $invoiceId, tenantId: $tenantId), $this->credentials(), 'pdf-key-lock');
        $document = OwnDocument::query()->sole();
        $this->useRenderer(new SpyPdfRenderer);

        DB::enableQueryLog();
        $completion = $this->app->make(OwnDocumentPdf::class)->complete($document->id);
        $queries = array_map(static fn (array $entry): string => strtolower((string) $entry['query']), DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(PdfCompletion::Stored, $completion);
        $locking = array_values(array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'for update')));
        $this->assertNotSame([], $locking);

        foreach ($locking as $sql) {
            $this->assertStringNotContainsString('invoicing_own_document_files', $sql);
        }
    }

    public function test_the_completion_command_finishes_old_pending_documents_and_skips_fresh_ones(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->useRenderer(new SpyPdfRenderer(failing: true));

        foreach (['pdf-key-7a' => 120, 'pdf-key-7b' => 120, 'pdf-key-7c' => 0] as $key => $ageSeconds) {
            $this->travelTo(now()->subSeconds($ageSeconds));

            $this->provider()->issue($this->invoiceData(id: $this->insertInvoiceRow($tenantId, $key), tenantId: $tenantId), $this->credentials(), $key);

            $this->travelBack();
        }

        $working = $this->useRenderer(new SpyPdfRenderer);

        $this->assertSame(0, Artisan::call(CompleteOwnPdfs::NAME));
        $this->assertSame(2, $working->renders);
        $this->assertSame(2, OwnDocumentFile::query()->count());
        $this->assertSame(1, DB::table('invoicing_own_documents as d')->leftJoin('invoicing_own_document_files as f', 'f.document_id', '=', 'd.id')->whereNull('f.id')->count());
        $this->assertStringContainsString('1 still pending', Artisan::output());
    }

    public function test_the_file_row_is_immutable_and_unique_per_document(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->issue($tenantId, 'pdf-key-8');
        $file = OwnDocumentFile::query()->sole();

        try {
            $file->forceFill(['bytes' => 1])->save();
            $this->fail('A stored file row must not be updated.');
        } catch (LogicException) {
        }

        try {
            $file->delete();
            $this->fail('A stored file row must not be deleted.');
        } catch (LogicException) {
        }

        foreach (['UPDATE invoicing_own_document_files SET bytes = 1', 'DELETE FROM invoicing_own_document_files'] as $statement) {
            try {
                DB::statement($statement);
                $this->fail('The database must refuse: '.$statement);
            } catch (QueryException $exception) {
                $this->assertStringContainsString('immutable', $exception->getMessage());
            }
        }

        $this->expectException(QueryException::class);
        DB::table('invoicing_own_document_files')->insert([
            'tenant_id' => $tenantId,
            'document_id' => $file->document_id,
            'sha256' => str_repeat('a', 64),
            'sha3_512' => str_repeat('b', 128),
            'bytes' => 1,
            'rendered_at' => now(),
            'renderer' => 'dompdf',
            'renderer_version' => '1',
            'created_at' => now(),
        ]);
    }

    public function test_a_file_requires_a_document_belonging_to_the_current_tenant(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->insertRawDocument($tenantId, $this->openSeriesRow()->id, 1);
        $id = OwnDocument::query()->sole()->id;
        [$otherTenant] = $this->tenantWithMember();

        foreach ([[$otherTenant, $id], [$tenantId, $id + 1]] as [$tenant, $document]) {
            try {
                $this->actAsTenant($tenant);
                OwnDocumentFile::query()->create([
                    'document_id' => $document,
                    'sha256' => str_repeat('a', 64),
                    'sha3_512' => str_repeat('b', 128),
                    'bytes' => 1,
                    'rendered_at' => now(),
                    'renderer' => 'dompdf',
                    'renderer_version' => '1',
                    'created_at' => now(),
                ]);
                $this->fail('The document must exist in the file tenant.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('Missing own document for this tenant', $exception->getMessage());
            }
        }
    }

    public function test_the_verify_command_checks_the_stored_pdf_digest(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->issue($tenantId, 'pdf-key-9');
        $document = OwnDocument::query()->sole();

        $this->assertSame(0, Artisan::call(VerifyOwnDocuments::NAME));

        $path = (string) DB::table('invoicing_invoices')->where('id', $document->invoice_id)->value('pdf_path');
        Storage::disk('s3')->put($path, "%PDF-1.7\ntampered\n%%EOF");

        $this->assertSame(1, Artisan::call(VerifyOwnDocuments::NAME));
        $this->assertStringContainsString('stored PDF SHA-256 mismatch', Artisan::output());
        $this->assertSame(0, Artisan::call(VerifyOwnDocuments::NAME, ['--skip-pdf' => true]));
    }

    public function test_without_a_file_row_the_fetch_returns_null_and_the_download_is_refused(): void
    {
        [$tenantId, $owner] = $this->readyTenant();
        $this->useRenderer(new SpyPdfRenderer(failing: true));
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-10');

        $this->provider()->issue($this->invoiceData(id: $invoiceId, tenantId: $tenantId), $this->credentials(), 'pdf-key-10');

        $document = OwnDocument::query()->sole();
        $this->assertNull($this->provider()->fetchPdf((string) $document->id, $this->credentials()));
        $this->assertNull($this->provider()->fetchPdf('not-a-number', $this->credentials()));
        $this->actingAs($owner)->get(route('invoicing.pdf', $invoiceId))->assertNotFound();
    }

    public function test_a_store_exception_keeps_the_issue_and_the_retry_reuses_the_staged_bytes(): void
    {
        [$tenantId] = $this->readyTenant();
        $flaky = new FlakyPdfStore($this->app->make(InvoicePdfStore::class), 1, false);
        $this->app->instance(InvoicePdfStore::class, $flaky);
        $renderer = $this->useRenderer(new SpyPdfRenderer);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-11');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);

        $result = $this->provider()->issue($invoice, $this->credentials(), 'pdf-key-11');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertNotNull($result->invoiceNumber);
        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertSame(0, OwnDocumentFile::query()->count());
        $this->assertSame(2, $this->openSeriesRow()->next_sequence);
        $document = OwnDocument::query()->sole();
        $staged = $this->staging()->read($document, $renderer->name(), $renderer->version());
        $this->assertNotNull($staged);

        $this->provider()->reconcile($invoice, $this->credentials(), 'pdf-key-11');

        $file = OwnDocumentFile::query()->sole();
        $this->assertSame(1, $renderer->renders);
        $this->assertSame(2, $flaky->calls);
        $this->assertSame(hash('sha256', (string) $staged), $file->sha256);
        $this->assertSame($staged, $this->provider()->fetchPdf((string) $document->id, $this->credentials()));
    }

    public function test_a_store_that_succeeded_but_lost_its_answer_is_neither_rendered_again_nor_overwritten(): void
    {
        [$tenantId] = $this->readyTenant();
        $flaky = new FlakyPdfStore($this->app->make(InvoicePdfStore::class), 1, true);
        $this->app->instance(InvoicePdfStore::class, $flaky);
        $renderer = $this->useRenderer(new SpyPdfRenderer);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-13');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);

        $this->provider()->issue($invoice, $this->credentials(), 'pdf-key-13');

        $prefix = sprintf('tenants/%d/invoices/%d', $tenantId, $invoiceId);
        $objects = Storage::disk('s3')->allFiles($prefix);
        $this->assertCount(1, $objects);
        $before = Storage::disk('s3')->get($objects[0]);
        $this->assertSame(0, OwnDocumentFile::query()->count());

        $this->provider()->reconcile($invoice, $this->credentials(), 'pdf-key-13');

        $this->assertSame(1, $renderer->renders);
        $this->assertSame($objects, Storage::disk('s3')->allFiles($prefix));
        $this->assertSame($before, Storage::disk('s3')->get($objects[0]));
        $this->assertSame(hash('sha256', (string) $before), OwnDocumentFile::query()->sole()->sha256);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_a_damaged_staged_object_is_discarded_and_the_pdf_is_rendered_again(bool $preservePdfMarkers): void
    {
        [$tenantId] = $this->readyTenant();
        $renderer = $this->useRenderer(new SpyPdfRenderer);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-14');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);
        $this->app->instance(InvoicePdfStore::class, new FlakyPdfStore($this->app->make(InvoicePdfStore::class), 1, false));
        $this->provider()->issue($invoice, $this->credentials(), 'pdf-key-14');
        $document = OwnDocument::query()->sole();
        $stagedPath = $this->staging()->path($document, $renderer->name(), $renderer->version());
        $original = (string) Storage::disk('s3')->get($stagedPath);
        Storage::disk('s3')->put($stagedPath, $preservePdfMarkers ? substr($original, 0, 32)."%PDF-1.7\ntampered\n%%EOF" : 'truncated');
        $log = Log::spy();

        $result = $this->provider()->reconcile($invoice, $this->credentials(), 'pdf-key-14');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame(2, $renderer->renders);
        $file = OwnDocumentFile::query()->sole();
        $pdf = (string) $this->provider()->fetchPdf((string) $document->id, $this->credentials());
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame($file->sha256, hash('sha256', $pdf));
        $this->assertSame($pdf, $this->staging()->read($document, $renderer->name(), $renderer->version()));
        $log->shouldHaveReceived('critical')->withArgs(static fn (string $message): bool => $message === 'invoicing-own.pdf.staged_invalid')->once();
    }

    public function test_an_overwrite_during_staging_stops_before_archiving_or_recording_a_file(): void
    {
        [$tenantId] = $this->readyTenant();
        $disk = $this->createMock(Filesystem::class);
        $disk->method('exists')->willReturn(false, true);
        $disk->expects($this->once())->method('put')->willReturn(true);
        $disk->method('get')->willReturnCallback(static function (): string {
            $other = "%PDF-1.7\noverwritten\n%%EOF";

            return hash('sha256', OwnDocument::query()->sole()->payload_sha256.$other, true).$other;
        });
        $disk->expects($this->once())->method('delete')->willReturn(true);
        Storage::set('staging', $disk);
        config(['invoicing-own.pdf.staging_disk' => 'staging']);
        $log = Log::spy();

        $result = $this->issue($tenantId, 'staging-overwrite');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame(0, OwnDocumentFile::query()->count());
        $this->assertSame([], Storage::disk('s3')->allFiles());
        $log->shouldHaveReceived('critical')->withArgs(static fn (string $message): bool => $message === 'invoicing-own.pdf.staging_digest_mismatch')->once();
    }

    public function test_an_object_overwritten_after_the_store_fails_the_digest_check_and_records_no_file_row(): void
    {
        [$tenantId] = $this->readyTenant();
        $renderer = $this->useRenderer(new SpyPdfRenderer);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-19');
        $prefix = sprintf('tenants/%d/invoices/%d', $tenantId, $invoiceId);
        $this->app->instance(InvoicePdfStore::class, new FlakyPdfStore($this->app->make(InvoicePdfStore::class), 0, false, $prefix));
        $log = Log::spy();

        $result = $this->provider()->issue($this->invoiceData(id: $invoiceId, tenantId: $tenantId), $this->credentials(), 'pdf-key-19');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame(0, OwnDocumentFile::query()->count());
        $this->assertSame(1, $renderer->renders);
        $log->shouldHaveReceived('critical')->withArgs(static fn (string $message): bool => $message === 'invoicing-own.pdf.archive_digest_mismatch')->once();
        $this->assertNull($this->provider()->fetchPdf((string) OwnDocument::query()->sole()->id, $this->credentials()));
    }

    public function test_a_repeated_issue_of_an_issued_invoice_is_refused_and_the_pdf_is_completed_by_the_command_and_then_archived(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->useRenderer(new SpyPdfRenderer(failing: true));
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-15');
        $invoice = $this->invoiceData(id: $invoiceId, tenantId: $tenantId);
        $this->provider()->issue($invoice, $this->credentials(), 'pdf-key-15');
        $document = OwnDocument::query()->sole();
        DB::table('invoicing_invoices')->where('id', $invoiceId)->update(['status' => 'issued', 'provider_invoice_id' => (string) $document->id]);

        $issued = $this->invoiceData(id: $invoiceId, tenantId: $tenantId, status: InvoiceStatus::Issued);

        try {
            $this->provider()->issue($issued, $this->credentials(), 'pdf-key-15');
            $this->fail('An issued invoice must not be issued again.');
        } catch (InvoiceProviderRejected $rejected) {
            $this->assertSame('invalid_invoice_state', $rejected->reason);
        }

        $this->assertSame(0, OwnDocumentFile::query()->count());

        $working = $this->useRenderer(new SpyPdfRenderer);
        config(['invoicing.providers.own' => OwnInvoiceProvider::class]);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('own', []);
        $job = 'FountainTrade\\Invoicing\\Jobs\\ArchiveInvoicePdf';

        try {
            dispatch_sync(new $job($tenantId, $invoiceId));
            $this->fail('The archive job must wait while no PDF exists.');
        } catch (\RuntimeException) {
            $this->assertSame(0, $working->renders);
        }

        $this->travel(2)->minutes();
        $this->assertSame(0, Artisan::call(CompleteOwnPdfs::NAME));
        $this->travelBack();
        dispatch_sync(new $job($tenantId, $invoiceId));

        $this->assertSame(1, $working->renders);
        $this->assertSame(1, OwnDocumentFile::query()->count());
        $this->assertNotNull(DB::table('invoicing_invoices')->where('id', $invoiceId)->value('pdf_path'));
        $this->assertSame(2, $this->openSeriesRow()->next_sequence);
    }

    public function test_the_scheduled_command_is_registered_with_a_bounded_overlap_lock_and_completes_issued_invoices(): void
    {
        [$tenantId] = $this->readyTenant();
        $event = collect($this->app->make(Schedule::class)->events())->first(static fn ($candidate): bool => str_contains((string) $candidate->command, CompleteOwnPdfs::NAME));
        $this->assertNotNull($event);
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);

        $this->useRenderer(new SpyPdfRenderer(failing: true));
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-16');
        $this->provider()->issue($this->invoiceData(id: $invoiceId, tenantId: $tenantId), $this->credentials(), 'pdf-key-16');
        DB::table('invoicing_invoices')->where('id', $invoiceId)->update(['status' => 'issued']);
        $this->useRenderer(new SpyPdfRenderer);

        $this->travel(2)->minutes();
        $this->assertSame(0, Artisan::call(CompleteOwnPdfs::NAME));
        $this->travelBack();

        $this->assertSame(1, OwnDocumentFile::query()->count());
        $this->assertNotNull(DB::table('invoicing_invoices')->where('id', $invoiceId)->value('pdf_path'));
    }

    public function test_the_command_stops_starting_documents_after_its_time_budget_and_bounds_the_budget(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->useRenderer(new SpyPdfRenderer(failing: true));

        foreach (['pdf-key-17', 'pdf-key-18'] as $key) {
            $this->provider()->issue($this->invoiceData(id: $this->insertInvoiceRow($tenantId, $key), tenantId: $tenantId), $this->credentials(), $key);
        }

        $slow = $this->useRenderer(new SpyPdfRenderer(delayMicroseconds: 1_200_000));
        $this->travel(2)->minutes();

        $this->assertSame(2, Artisan::call(CompleteOwnPdfs::NAME, ['--max-seconds' => '61']));
        $this->assertSame(0, $slow->renders);
        Artisan::call(CompleteOwnPdfs::NAME, ['--max-seconds' => '1']);
        $this->travelBack();

        $this->assertSame(1, $slow->renders);
        $this->assertSame(1, OwnDocumentFile::query()->count());
        $this->assertStringContainsString('1 still pending', Artisan::output());
    }

    private function staging(): OwnPdfStaging
    {
        return $this->app->make(OwnPdfStaging::class);
    }

    public function test_the_archive_fetch_never_renders_and_the_command_completes_a_pending_pdf_exactly_once(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->useRenderer(new SpyPdfRenderer(failing: true));
        $invoiceId = $this->insertInvoiceRow($tenantId, 'pdf-key-12');
        $this->provider()->issue($this->invoiceData(id: $invoiceId, tenantId: $tenantId), $this->credentials(), 'pdf-key-12');
        $document = OwnDocument::query()->sole();
        $this->assertSame(0, OwnDocumentFile::query()->count());

        $working = $this->useRenderer(new SpyPdfRenderer);
        $this->assertNull($this->provider()->fetchPdf((string) $document->id, $this->credentials()));
        $this->assertSame(0, $working->renders);

        $this->travel(2)->minutes();
        $this->assertSame(0, Artisan::call(CompleteOwnPdfs::NAME));
        $this->travelBack();
        $first = $this->provider()->fetchPdf((string) $document->id, $this->credentials());
        $second = $this->provider()->fetchPdf((string) $document->id, $this->credentials());

        $this->assertNotNull($first);
        $this->assertSame($first, $second);
        $this->assertSame(1, $working->renders);
        $this->assertSame(1, OwnDocumentFile::query()->count());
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

    private function issue(int $tenantId, string $key, ?InvoiceData $invoice = null): InvoiceProviderResult
    {
        $invoiceId = $this->insertInvoiceRow($tenantId, $key);

        return $this->provider()->issue($invoice ?? $this->invoiceData(id: $invoiceId, tenantId: $tenantId), $this->credentials(), $key);
    }
}

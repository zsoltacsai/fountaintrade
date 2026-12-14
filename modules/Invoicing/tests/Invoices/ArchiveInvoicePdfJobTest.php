<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Jobs\ArchiveInvoicePdf;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Fakes\FakeInvoiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

final class ArchiveInvoicePdfJobTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        FakeInvoiceProvider::$pdfContents = null;
        config(['invoicing.providers.fake' => FakeInvoiceProvider::class]);
    }

    protected function tearDown(): void
    {
        FakeInvoiceProvider::$pdfContents = null;
        parent::tearDown();
    }

    public function test_it_archives_an_issued_invoice_pdf_idempotently(): void
    {
        Storage::fake('s3');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $settings = $this->app->make(InvoiceProviderSettingsDirectory::class);
        $settings->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $invoice->forceFill([
            'status' => InvoiceStatus::Issued,
            'provider_code' => 'fake',
            'provider_invoice_id' => 'provider-123',
            'invoice_number' => 'FAKE-2026-001',
            'issued_at' => now()->toImmutable(),
        ])->save();
        FakeInvoiceProvider::$pdfContents = "%PDF-1.7\nissued\n%%EOF";
        $job = new ArchiveInvoicePdf($tenantId, $invoice->id);
        $job->handle(
            $this->app->make(InvoiceProviderRegistry::class),
            $this->app->make(InvoiceProviderSettingsDirectory::class),
            $this->app->make(InvoicePdfArchive::class),
        );
        $invoice->refresh();
        $path = $invoice->pdf_path;

        self::assertNotNull($path);
        Storage::disk('s3')->assertExists($path);
        $job->handle(
            $this->app->make(InvoiceProviderRegistry::class),
            $this->app->make(InvoiceProviderSettingsDirectory::class),
            $this->app->make(InvoicePdfArchive::class),
        );
        self::assertSame($path, $invoice->fresh()->pdf_path);
        self::assertSame(5, $job->tries);
        self::assertSame([15, 60, 180, 600], $job->backoff);
    }

    public function test_it_archives_on_the_configured_pdf_disk(): void
    {
        Storage::fake('s3');
        Storage::fake('files');
        config(['invoicing.pdf.disk' => 'files']);
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $invoice->forceFill([
            'status' => InvoiceStatus::Issued,
            'provider_code' => 'fake',
            'provider_invoice_id' => 'provider-123',
            'invoice_number' => 'FAKE-2026-001',
            'issued_at' => now()->toImmutable(),
        ])->save();
        FakeInvoiceProvider::$pdfContents = "%PDF-1.7\nissued\n%%EOF";

        (new ArchiveInvoicePdf($tenantId, $invoice->id))->handle(
            $this->app->make(InvoiceProviderRegistry::class),
            $this->app->make(InvoiceProviderSettingsDirectory::class),
            $this->app->make(InvoicePdfArchive::class),
        );

        $path = $invoice->fresh()->pdf_path;

        self::assertNotNull($path);
        Storage::disk('files')->assertExists($path);
        Storage::disk('s3')->assertMissing($path);
        self::assertSame(FakeInvoiceProvider::$pdfContents, $this->app->make(InvoicePdfArchive::class)->contents($invoice->fresh()));
    }

    public function test_it_declares_a_timeout_below_every_queue_retry_after(): void
    {
        $job = new ArchiveInvoicePdf(1, 1);

        self::assertSame(60, $job->timeout);
        self::assertTrue($job->failOnTimeout);
        self::assertSame(5, $job->tries);
        self::assertSame([15, 60, 180, 600], $job->backoff);

        foreach (config('queue.connections') as $connection) {
            if (isset($connection['retry_after'])) {
                self::assertGreaterThan($job->timeout, (int) $connection['retry_after']);
            }
        }
    }

    public function test_it_runs_on_the_invoicing_queue(): void
    {
        self::assertSame('invoicing', (new ArchiveInvoicePdf(1, 1))->queue);
    }

    public function test_it_retries_when_the_provider_pdf_is_not_ready(): void
    {
        Storage::fake('s3');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $invoice->forceFill([
            'status' => InvoiceStatus::Issued,
            'provider_code' => 'fake',
            'provider_invoice_id' => 'provider-123',
            'invoice_number' => 'FAKE-2026-001',
            'issued_at' => now()->toImmutable(),
        ])->save();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invoice PDF is not available yet.');

        (new ArchiveInvoicePdf($tenantId, $invoice->id))->handle(
            $this->app->make(InvoiceProviderRegistry::class),
            $this->app->make(InvoiceProviderSettingsDirectory::class),
            $this->app->make(InvoicePdfArchive::class),
        );
    }
}

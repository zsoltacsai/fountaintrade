<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Console\ArchiveMissingInvoicePdfs;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Invoices\InvoicePdfWriteFailed;
use FountainTrade\Invoicing\Jobs\ArchiveInvoicePdf;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class InvoicePdfRecoveryTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
        $this->actingAs($manager);
    }

    public function test_a_refused_object_write_is_not_recorded_as_a_stored_pdf(): void
    {
        $invoice = $this->issuedInvoice();
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->andReturn(false);
        $disk->shouldReceive('put')->once()->andReturn(false);
        Storage::set((string) config('invoicing.pdf.disk'), $disk);

        try {
            $this->app->make(InvoicePdfArchive::class)->store($invoice, "%PDF-1.7\nx\n%%EOF");
            $this->fail('The refused write must raise an exception.');
        } catch (InvoicePdfWriteFailed) {
        }

        $stored = $invoice->refresh();
        $this->assertNull($stored->pdf_path);
        $this->assertNull($stored->pdf_sha256);
    }

    public function test_a_write_that_leaves_no_object_behind_is_not_recorded_either(): void
    {
        $invoice = $this->issuedInvoice();
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->andReturn(false);
        $disk->shouldReceive('put')->once()->andReturn(true);
        Storage::set((string) config('invoicing.pdf.disk'), $disk);

        $this->expectException(InvoicePdfWriteFailed::class);

        try {
            $this->app->make(InvoicePdfArchive::class)->store($invoice, "%PDF-1.7\nx\n%%EOF");
        } finally {
            $this->assertNull($invoice->refresh()->pdf_path);
        }
    }

    public function test_the_recovery_command_queues_only_old_enough_issued_invoices_without_a_pdf(): void
    {
        Queue::fake();
        $missing = $this->issuedInvoice(issuedMinutesAgo: 30);
        $this->issuedInvoice(issuedMinutesAgo: 2);
        $this->issuedInvoice(issuedMinutesAgo: 60 * 24 * 10);
        $stored = $this->issuedInvoice(issuedMinutesAgo: 30);
        $stored->forceFill(['pdf_path' => 'tenants/x/y.pdf', 'pdf_sha256' => str_repeat('a', 64)])->save();
        $draft = $this->issuedInvoice(issuedMinutesAgo: 30);
        $draft->forceFill(['status' => InvoiceStatus::Draft])->save();

        $this->assertSame(0, Artisan::call(ArchiveMissingInvoicePdfs::NAME));

        Queue::assertPushed(ArchiveInvoicePdf::class, 1);
        Queue::assertPushed(ArchiveInvoicePdf::class, static fn (ArchiveInvoicePdf $job): bool => $job->invoiceId === $missing->id && $job->tenantId === $missing->tenant_id);
    }

    public function test_the_recovery_command_is_scheduled(): void
    {
        $scheduled = array_filter(
            $this->app->make(Schedule::class)->events(),
            static fn (ScheduledEvent $event): bool => str_contains((string) $event->command, ArchiveMissingInvoicePdfs::NAME),
        );

        $this->assertCount(1, $scheduled);
    }

    public function test_a_permanently_failed_job_is_logged_with_the_invoice_reference(): void
    {
        $log = Log::spy();

        (new ArchiveInvoicePdf($this->tenantId, 42))->failed(new RuntimeException('secret detail'));

        $tenantId = $this->tenantId;

        $log->shouldHaveReceived('error')->withArgs(static fn (string $message, array $context): bool => $message === 'invoicing.pdf_archive_failed'
            && $context['invoice_id'] === 42
            && $context['tenant_id'] === $tenantId
            && $context['failure'] === RuntimeException::class
            && ! in_array('secret detail', $context, true))->once();
    }

    public function test_the_archive_job_is_unique_per_invoice(): void
    {
        $this->assertSame($this->tenantId.':42', (new ArchiveInvoicePdf($this->tenantId, 42))->uniqueId());
    }

    private function issuedInvoice(int $issuedMinutesAgo = 0): Invoice
    {
        $this->post(route('invoicing.store'), $this->invoicePayload())->assertSessionHasNoErrors();
        $invoice = Invoice::withoutTenantScope()->where('tenant_id', $this->tenantId)->orderByDesc('id')->firstOrFail();
        $invoice->forceFill([
            'status' => InvoiceStatus::Issued,
            'provider_code' => 'fake',
            'provider_invoice_id' => 'provider-'.$invoice->id,
            'invoice_number' => 'FAKE-'.$invoice->id,
            'issued_at' => now()->subMinutes($issuedMinutesAgo)->toImmutable(),
        ])->save();

        return $invoice;
    }
}

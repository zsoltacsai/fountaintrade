<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class InvoicePdfArchiveTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.development_issuer.enabled' => true]);
    }

    public function test_a_stored_invoice_pdf_is_private_tenant_scoped_and_downloadable(): void
    {
        Storage::fake('s3');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();

        $invoice->refresh();
        $contents = "%PDF-1.7\ninvoice-content\n%%EOF";
        $path = $this->app->make(InvoicePdfArchive::class)->store($invoice, $contents);

        Storage::disk('s3')->assertExists($path);
        $this->assertStringStartsWith(sprintf('tenants/%d/invoices/%d/', $tenantId, $invoice->id), $path);
        $this->actingAs($manager)
            ->getJson(route('invoicing.index'))
            ->assertOk()
            ->assertJsonPath('invoices.0.has_pdf', true)
            ->assertJsonMissingPath('invoices.0.pdf_path');

        $response = $this->actingAs($manager)->get(route('invoicing.pdf', ['invoice' => $invoice->id]));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertEqualsCanonicalizing(
            ['no-store', 'private'],
            array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))),
        );
        $this->assertSame($contents, $response->getContent());
    }

    public function test_a_tenant_cannot_download_another_tenants_invoice_pdf(): void
    {
        Storage::fake('s3');
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantB);
        $this->actingAs($managerB)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->where('tenant_id', $tenantB)->firstOrFail();
        $this->actingAs($managerB)->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();
        $invoice->refresh();
        $this->app->make(InvoicePdfArchive::class)->store($invoice, "%PDF-1.7\nprivate\n%%EOF");

        $this->actAsTenant($tenantA);

        $this->actingAs($managerA)
            ->get(route('invoicing.pdf', ['invoice' => $invoice->id]))
            ->assertNotFound();
    }

    public function test_an_invalid_pdf_is_rejected(): void
    {
        Storage::fake('s3');
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->expectExceptionMessage('invalid_pdf');
        $this->app->make(InvoicePdfArchive::class)->store($invoice, 'not-a-pdf');
    }

    public function test_a_failed_storage_write_is_not_recorded_as_a_stored_pdf(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload());
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->andReturn(false);
        $disk->shouldReceive('put')->once()->andReturn(false);
        Storage::set('s3', $disk);

        try {
            $this->app->make(InvoicePdfArchive::class)->store($invoice->refresh(), "%PDF-1.7\ninvoice-content\n%%EOF");
            $this->fail('The failed write was not reported.');
        } catch (RuntimeException) {
            $this->assertNull($invoice->refresh()->pdf_path);
            $this->assertNull($invoice->pdf_sha256);
        }
    }
}

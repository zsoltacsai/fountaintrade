<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ExpiredInvoicePdfPrunerTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.development_issuer.enabled' => true]);
        Storage::fake('s3');
    }

    public function test_only_the_expired_platform_pdfs_without_a_legal_hold_are_deleted_and_the_deletion_is_audited(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $expired = $this->storedInvoice($platformTenant, $platformManager, 14);
        $young = $this->storedInvoice($platformTenant, $platformManager, 5);
        $held = $this->storedInvoice($platformTenant, $platformManager, 14);
        $other = $this->storedInvoice($otherTenant, $otherManager, 14);
        DB::table('invoicing_invoices')->where('id', $held->id)->update(['legal_hold_at' => now()]);
        $expiredHash = (string) $expired->fresh()->pdf_sha256;
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(0, Artisan::call('ft:invoicing:prune-pdfs'));

        Storage::disk('s3')->assertMissing((string) $expired->pdf_path);
        Storage::disk('s3')->assertExists((string) $young->pdf_path);
        Storage::disk('s3')->assertExists((string) $held->pdf_path);
        Storage::disk('s3')->assertExists((string) $other->pdf_path);

        $deleted = Invoice::withoutTenantScope()->findOrFail($expired->id);

        $this->assertNotNull($deleted->pdf_deleted_at);
        $this->assertSame($expiredHash, $deleted->pdf_sha256);
        $this->assertSame($expired->pdf_path, $deleted->pdf_path);
        $this->assertSame($expired->invoice_number, $deleted->invoice_number);
        $this->assertSame($expired->gross_total, $deleted->gross_total);
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($young->id)->pdf_deleted_at);
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($held->id)->pdf_deleted_at);
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($other->id)->pdf_deleted_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.pdf_pruned')->count());
        $this->assertDatabaseHas('core_audit_logs', [
            'action' => 'invoicing.invoice.pdf_pruned',
            'tenant_id' => $platformTenant,
            'subject_id' => $expired->id,
        ]);

        $this->actAsTenant($platformTenant);
        $this->assertNull($this->app->make(InvoicePdfArchive::class)->contents($deleted));
        $this->actingAs($platformManager)->getJson(route('invoicing.index'))->assertOk()->assertJsonFragment(['has_pdf' => false]);
    }

    public function test_a_pdf_without_a_stored_hash_is_hashed_from_its_content_recorded_and_then_deleted(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $invoice = $this->storedInvoice($platformTenant, $platformManager, 14);
        $contentHash = hash('sha256', (string) Storage::disk('s3')->get((string) $invoice->pdf_path));
        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['pdf_sha256' => null, 'pdf_path' => 'tenants/'.$platformTenant.'/invoices/'.$invoice->id.'/legacy-name.pdf']);
        Storage::disk('s3')->put('tenants/'.$platformTenant.'/invoices/'.$invoice->id.'/legacy-name.pdf', (string) Storage::disk('s3')->get((string) $invoice->pdf_path));
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(0, Artisan::call('ft:invoicing:prune-pdfs'));

        $deleted = Invoice::withoutTenantScope()->findOrFail($invoice->id);

        $this->assertSame($contentHash, $deleted->pdf_sha256);
        $this->assertNotNull($deleted->pdf_deleted_at);
        Storage::disk('s3')->assertMissing('tenants/'.$platformTenant.'/invoices/'.$invoice->id.'/legacy-name.pdf');
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'invoicing.invoice.pdf_pruned', 'subject_id' => $invoice->id]);
    }

    public function test_an_unreadable_or_missing_object_is_never_deleted_or_marked_and_the_command_fails(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $invoice = $this->storedInvoice($platformTenant, $platformManager, 14);
        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['pdf_sha256' => null]);
        Storage::disk('s3')->delete((string) $invoice->pdf_path);
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(1, Artisan::call('ft:invoicing:prune-pdfs'));
        $this->assertStringContainsString('hash_unavailable', Artisan::output());

        $unchanged = Invoice::withoutTenantScope()->findOrFail($invoice->id);

        $this->assertNull($unchanged->pdf_deleted_at);
        $this->assertNull($unchanged->pdf_sha256);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.pdf_pruned')->count());
    }

    public function test_a_stored_hash_that_differs_from_the_content_blocks_the_deletion(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $invoice = $this->storedInvoice($platformTenant, $platformManager, 14);
        $storedHash = (string) $invoice->pdf_sha256;
        Storage::disk('s3')->put((string) $invoice->pdf_path, "%PDF-1.7\ntampered\n%%EOF");
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(1, Artisan::call('ft:invoicing:prune-pdfs'));
        $this->assertStringContainsString('hash_mismatch', Artisan::output());

        $unchanged = Invoice::withoutTenantScope()->findOrFail($invoice->id);

        Storage::disk('s3')->assertExists((string) $invoice->pdf_path);
        $this->assertNull($unchanged->pdf_deleted_at);
        $this->assertSame($storedHash, $unchanged->pdf_sha256);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidRetentionSettings(): array
    {
        return [
            'zero years' => [['platform_years' => 0]],
            'negative years' => [['platform_years' => '-1']],
            'years that are not a number' => [['platform_years' => 'many']],
            'empty years' => [['platform_years' => '']],
            'a tenant id that is not a number' => [['platform_tenant_id' => 'abc']],
            'a tenant id of zero' => [['platform_tenant_id' => '0']],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('invalidRetentionSettings')]
    public function test_the_pruner_refuses_to_run_with_invalid_retention_settings_even_as_a_dry_run(array $settings): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->storedInvoice($platformTenant, $platformManager, 14);
        config(['invoicing.retention' => ['platform_tenant_id' => $platformTenant, 'platform_years' => 13, ...$settings]]);
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(1, Artisan::call('ft:invoicing:prune-pdfs'));
        $this->assertStringContainsString('invalid', Artisan::output());
        $this->assertSame(1, Artisan::call('ft:invoicing:prune-pdfs', ['--dry-run' => true]));

        Storage::disk('s3')->assertExists((string) $invoice->pdf_path);
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($invoice->id)->pdf_deleted_at);
    }

    public function test_a_deleted_pdf_cannot_be_stored_again(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $invoice = $this->storedInvoice($platformTenant, $platformManager, 14);
        Artisan::call('ft:invoicing:prune-pdfs');

        $this->expectException(InvalidInvoice::class);

        $this->app->make(InvoicePdfArchive::class)->store(Invoice::withoutTenantScope()->findOrFail($invoice->id), "%PDF-1.7\ninvoice-content\n%%EOF");
    }

    public function test_a_dry_run_and_an_unconfigured_platform_tenant_delete_nothing(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->storedInvoice($platformTenant, $platformManager, 14);

        Artisan::call('ft:invoicing:prune-pdfs');
        Storage::disk('s3')->assertExists((string) $invoice->pdf_path);

        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        Artisan::call('ft:invoicing:prune-pdfs', ['--dry-run' => true]);

        $this->assertStringContainsString('Would delete 1 expired invoice PDFs.', Artisan::output());
        Storage::disk('s3')->assertExists((string) $invoice->pdf_path);
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($invoice->id)->pdf_deleted_at);
    }

    public function test_a_legal_hold_keeps_the_pdf_until_it_is_released_and_both_steps_are_audited(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $invoice = $this->storedInvoice($platformTenant, $platformManager, 14);

        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(0, Artisan::call('ft:invoicing:legal-hold', ['invoice' => $invoice->id, '--reason' => 'Tax audit']));
        Artisan::call('ft:invoicing:prune-pdfs');
        Storage::disk('s3')->assertExists((string) $invoice->pdf_path);

        $this->assertSame(0, Artisan::call('ft:invoicing:legal-hold', ['invoice' => $invoice->id, '--release' => true]));
        Artisan::call('ft:invoicing:prune-pdfs');
        Storage::disk('s3')->assertMissing((string) $invoice->pdf_path);

        $this->assertDatabaseHas('core_audit_logs', ['action' => 'invoicing.invoice.legal_hold_set', 'subject_id' => $invoice->id]);
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'invoicing.invoice.legal_hold_released', 'subject_id' => $invoice->id]);
    }

    public function test_a_legal_hold_cannot_be_set_on_an_unknown_invoice_or_after_the_deletion(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $invoice = $this->storedInvoice($platformTenant, $platformManager, 14);
        Artisan::call('ft:invoicing:prune-pdfs');

        $this->assertSame(1, Artisan::call('ft:invoicing:legal-hold', ['invoice' => $invoice->id]));
        $this->assertSame(1, Artisan::call('ft:invoicing:legal-hold', ['invoice' => 999999]));
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($invoice->id)->legal_hold_at);
    }

    private function storedInvoice(int $tenantId, User $manager, int $yearsAgo): Invoice
    {
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload())->assertSessionHasNoErrors();
        $id = (int) Invoice::withoutTenantScope()->where('tenant_id', $tenantId)->max('id');
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $id]), [
            'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
        ])->assertOk();
        DB::table('invoicing_invoices')->where('id', $id)->update(['invoice_date' => CarbonImmutable::now()->subYears($yearsAgo)->toDateString()]);
        $invoice = Invoice::withoutTenantScope()->findOrFail($id);
        $this->app->make(InvoicePdfArchive::class)->store($invoice, "%PDF-1.7\ninvoice-".$id."\n%%EOF");

        return $invoice->fresh();
    }
}

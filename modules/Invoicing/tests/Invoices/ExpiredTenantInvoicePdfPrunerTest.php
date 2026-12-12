<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Invoices\ExpiredTenantInvoicePdfPruner;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Concerns\StoresInvoicePdfs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ExpiredTenantInvoicePdfPrunerTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;
    use StoresInvoicePdfs;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.development_issuer.enabled' => true]);
        Storage::fake('s3');
    }

    public function test_the_pdfs_of_an_erased_tenant_are_deleted_only_after_the_export_window_and_the_deletion_is_audited(): void
    {
        [$erasedTenant, $erasedManager] = $this->tenantWithMember(SystemRole::Manager);
        [$activeTenant, $activeManager] = $this->tenantWithMember(SystemRole::Manager);
        [$pendingTenant, $pendingManager] = $this->tenantWithMember(SystemRole::Manager);
        $erased = $this->storedInvoice($erasedTenant, $erasedManager, 'a');
        $held = $this->storedInvoice($erasedTenant, $erasedManager, 'b');
        $active = $this->storedInvoice($activeTenant, $activeManager, 'c');
        $pending = $this->storedInvoice($pendingTenant, $pendingManager, 'd');
        DB::table('invoicing_invoices')->where('id', $held->id)->update(['legal_hold_at' => now()]);
        $completedAt = $this->erase($erasedTenant, $erasedManager);
        $lifecycle = $this->app->make(TenantLifecycle::class);
        $lifecycle->requestDeletion($pendingTenant, $pendingManager->id);
        $pruner = $this->app->make(ExpiredTenantInvoicePdfPruner::class);

        $before = $pruner->prune($completedAt->addDays(89));

        $this->assertSame(0, $before['pruned']);
        Storage::disk('s3')->assertExists((string) $erased->pdf_path);

        $result = $pruner->prune($completedAt->addDays(90));

        $this->assertSame(1, $result['pruned']);
        $this->assertSame(0, $result['failed']);
        Storage::disk('s3')->assertMissing((string) $erased->pdf_path);
        Storage::disk('s3')->assertExists((string) $held->pdf_path);
        Storage::disk('s3')->assertExists((string) $active->pdf_path);
        Storage::disk('s3')->assertExists((string) $pending->pdf_path);

        $deleted = Invoice::withoutTenantScope()->findOrFail($erased->id);

        $this->assertNotNull($deleted->pdf_deleted_at);
        $this->assertSame($erased->pdf_path, $deleted->pdf_path);
        $this->assertSame($erased->pdf_sha256, $deleted->pdf_sha256);
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($held->id)->pdf_deleted_at);
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($active->id)->pdf_deleted_at);
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($pending->id)->pdf_deleted_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.pdf_pruned')->count());
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'invoicing.invoice.pdf_pruned', 'tenant_id' => $erasedTenant, 'subject_id' => $erased->id]);
    }

    public function test_the_platform_tenant_pdfs_follow_the_retention_years_even_if_the_workspace_is_erased(): void
    {
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $invoice = $this->storedInvoice($platformTenant, $platformManager, 'a');
        $completedAt = $this->erase($platformTenant, $platformManager);

        $result = $this->app->make(ExpiredTenantInvoicePdfPruner::class)->prune($completedAt->addDays(400));

        $this->assertSame(0, $result['pruned']);
        Storage::disk('s3')->assertExists((string) $invoice->pdf_path);
    }

    public function test_a_dry_run_and_the_command_report_without_or_with_deleting(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->storedInvoice($tenantId, $manager, 'a');
        $completedAt = $this->erase($tenantId, $manager);
        $this->travelTo($completedAt->addDays(91));
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(0, Artisan::call('ft:invoicing:prune-tenant-pdfs', ['--dry-run' => true]));
        $this->assertStringContainsString('Would delete 1 invoice PDFs of 1 erased workspace(s).', Artisan::output());
        Storage::disk('s3')->assertExists((string) $invoice->pdf_path);

        $this->assertSame(0, Artisan::call('ft:invoicing:prune-tenant-pdfs'));
        Storage::disk('s3')->assertMissing((string) $invoice->pdf_path);
    }

    public function test_an_unreadable_object_is_skipped_and_the_command_fails(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->storedInvoice($tenantId, $manager, 'a');
        Storage::disk('s3')->delete((string) $invoice->pdf_path);
        $completedAt = $this->erase($tenantId, $manager);
        $this->travelTo($completedAt->addDays(91));
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(1, Artisan::call('ft:invoicing:prune-tenant-pdfs'));
        $this->assertStringContainsString('hash_unavailable', Artisan::output());
        $this->assertNull(Invoice::withoutTenantScope()->findOrFail($invoice->id)->pdf_deleted_at);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidWindows(): array
    {
        return [
            'zero' => [0],
            'negative' => ['-5'],
            'text' => ['soon'],
            'empty' => [''],
            'too long' => [5000],
            'missing' => [null],
        ];
    }

    #[DataProvider('invalidWindows')]
    public function test_an_invalid_export_window_setting_stops_the_pruning(mixed $configured): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->storedInvoice($tenantId, $manager, 'a');
        $completedAt = $this->erase($tenantId, $manager);
        config(['invoicing.retention.tenant_export_days' => $configured]);
        $this->travelTo($completedAt->addDays(400));
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->assertSame(1, Artisan::call('ft:invoicing:prune-tenant-pdfs'));
        $this->assertStringContainsString('invalid_tenant_export_days', Artisan::output());
        $this->assertSame(1, Artisan::call('ft:invoicing:prune-tenant-pdfs', ['--dry-run' => true]));
        Storage::disk('s3')->assertExists((string) $invoice->pdf_path);
    }

    public function test_a_configured_export_window_is_used(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $invoice = $this->storedInvoice($tenantId, $manager, 'a');
        $completedAt = $this->erase($tenantId, $manager);
        config(['invoicing.retention.tenant_export_days' => '30']);
        $pruner = $this->app->make(ExpiredTenantInvoicePdfPruner::class);

        $this->assertSame(0, $pruner->prune($completedAt->addDays(29))['pruned']);
        $this->assertSame(1, $pruner->prune($completedAt->addDays(30))['pruned']);
        Storage::disk('s3')->assertMissing((string) $invoice->pdf_path);
    }
}

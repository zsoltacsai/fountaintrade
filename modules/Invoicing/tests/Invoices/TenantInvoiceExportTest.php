<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Invoicing\Invoices\ExpiredTenantInvoicePdfPruner;
use FountainTrade\Invoicing\Invoices\TenantInvoiceExport;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Privacy\InvoicingTenantData;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Concerns\StoresInvoicePdfs;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

final class TenantInvoiceExportTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;
    use StoresInvoicePdfs;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoicing.development_issuer.enabled' => true, 'core_privacy.export_disk' => 'exports']);
        Storage::fake('s3');
        Storage::fake('exports');
    }

    public function test_the_export_command_packs_the_stored_pdfs_with_a_manifest_and_leaves_out_deleted_ones(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $first = $this->storedInvoice($tenantId, $manager, 'a');
        $second = $this->storedInvoice($tenantId, $manager, 'b');
        $deleted = $this->storedInvoice($tenantId, $manager, 'c');
        $this->storedInvoice($otherTenant, $otherManager, 'd');
        DB::table('invoicing_invoices')->where('id', $deleted->id)->update(['pdf_deleted_at' => now()]);
        $this->erase($tenantId, $manager);

        $this->assertSame(0, Artisan::call('ft:invoicing:export-tenant-pdfs', ['tenant' => (string) $tenantId]));

        $files = Storage::disk('exports')->files('tenant-exports/'.$tenantId);

        $this->assertCount(1, $files);
        $this->assertMatchesRegularExpression('/invoice-pdfs-\d{8}-\d{6}\.zip$/', $files[0]);

        $archive = $this->openArchive((string) Storage::disk('exports')->get($files[0]));

        $this->assertSame(3, $archive->numFiles);
        $this->assertSame((string) Storage::disk('s3')->get((string) $first->pdf_path), $archive->getFromName('invoice-'.$first->id.'.pdf'));
        $this->assertSame((string) Storage::disk('s3')->get((string) $second->pdf_path), $archive->getFromName('invoice-'.$second->id.'.pdf'));
        $this->assertFalse($archive->getFromName('invoice-'.$deleted->id.'.pdf'));
        $this->assertStringContainsString((string) $first->pdf_sha256, (string) $archive->getFromName('manifest.csv'));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.tenant_pdfs.exported')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_tampered_object_is_left_out_and_the_command_reports_it(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $good = $this->storedInvoice($tenantId, $manager, 'a');
        $tampered = $this->storedInvoice($tenantId, $manager, 'b');
        Storage::disk('s3')->put((string) $tampered->pdf_path, "%PDF-1.7\ntampered\n%%EOF");
        $this->erase($tenantId, $manager);

        $this->assertSame(1, Artisan::call('ft:invoicing:export-tenant-pdfs', ['tenant' => (string) $tenantId]));

        $archive = $this->openArchive((string) Storage::disk('exports')->get(Storage::disk('exports')->files('tenant-exports/'.$tenantId)[0]));

        $this->assertNotFalse($archive->getFromName('invoice-'.$good->id.'.pdf'));
        $this->assertFalse($archive->getFromName('invoice-'.$tampered->id.'.pdf'));
    }

    public function test_a_failed_archive_write_aborts_the_export_without_an_audit_entry(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->storedInvoice($tenantId, $manager, 'a');
        $this->erase($tenantId, $manager);
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('writeStream')->once()->andReturn(false);
        Storage::set('exports', $disk);

        try {
            $this->app->make(TenantInvoiceExport::class)->build($tenantId, CarbonImmutable::now());
            $this->fail('The failed write was not reported.');
        } catch (RuntimeException) {
            $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing.tenant_pdfs.exported')->count());
        }
    }

    public function test_the_command_refuses_a_bad_id_and_a_workspace_without_stored_pdfs(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->erase($tenantId, $manager);

        $this->assertSame(1, Artisan::call('ft:invoicing:export-tenant-pdfs', ['tenant' => 'abc']));
        $this->assertSame(1, Artisan::call('ft:invoicing:export-tenant-pdfs', ['tenant' => (string) $tenantId]));
        $this->assertStringContainsString('No stored invoice PDF could be exported', Artisan::output());
        $this->assertSame([], Storage::disk('exports')->allFiles());
    }

    public function test_the_export_is_only_for_an_erased_workspace_inside_its_window(): void
    {
        [$activeTenant, $activeManager] = $this->tenantWithMember(SystemRole::Manager);
        [$pendingTenant, $pendingManager] = $this->tenantWithMember(SystemRole::Manager);
        [$elapsedTenant, $elapsedManager] = $this->tenantWithMember(SystemRole::Manager);
        [$platformTenant, $platformManager] = $this->tenantWithMember(SystemRole::Manager);
        config(['invoicing.retention.platform_tenant_id' => $platformTenant]);
        $this->storedInvoice($activeTenant, $activeManager, 'a');
        $this->storedInvoice($pendingTenant, $pendingManager, 'b');
        $this->storedInvoice($elapsedTenant, $elapsedManager, 'c');
        $this->storedInvoice($platformTenant, $platformManager, 'd');
        $elapsedAt = $this->erase($elapsedTenant, $elapsedManager);
        $this->erase($platformTenant, $platformManager);
        $this->app->make(TenantLifecycle::class)->requestDeletion($pendingTenant, $pendingManager->id);

        $this->assertRefused($activeTenant, 'no carried-out deletion');
        $this->assertRefused($pendingTenant, 'no carried-out deletion');
        $this->assertRefused($platformTenant, 'platform tenant');

        $this->travelTo($elapsedAt->addDays(90));
        $this->assertRefused($elapsedTenant, 'export window of the erased workspace has elapsed');

        $this->travelTo($elapsedAt->addDays(89));
        $this->assertSame(0, Artisan::call('ft:invoicing:export-tenant-pdfs', ['tenant' => (string) $elapsedTenant]));

        $this->assertCount(1, Storage::disk('exports')->allFiles());
    }

    public function test_an_invalid_export_window_setting_stops_the_export(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->storedInvoice($tenantId, $manager, 'a');
        $this->erase($tenantId, $manager);
        config(['invoicing.retention.tenant_export_days' => 'soon']);

        $this->assertRefused($tenantId, 'invalid_tenant_export_days');
    }

    public function test_the_archive_entry_names_are_built_from_the_invoice_id_only_and_the_manifest_cell_is_neutralized(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $first = $this->storedInvoice($tenantId, $manager, 'a');
        $second = $this->storedInvoice($tenantId, $manager, 'b');
        DB::table('invoicing_invoices')->where('id', $first->id)->update(['invoice_number' => '../../etc/passwd']);
        DB::table('invoicing_invoices')->where('id', $second->id)->update(['invoice_number' => '=HYPERLINK("http://example.test")']);
        $this->erase($tenantId, $manager);

        $this->assertSame(0, Artisan::call('ft:invoicing:export-tenant-pdfs', ['tenant' => (string) $tenantId]));

        $archive = $this->openArchive((string) Storage::disk('exports')->get(Storage::disk('exports')->files('tenant-exports/'.$tenantId)[0]));
        $names = [];

        for ($index = 0; $index < $archive->numFiles; $index++) {
            $names[] = (string) $archive->getNameIndex($index);
        }

        sort($names, SORT_NATURAL);

        $this->assertSame(['invoice-'.$first->id.'.pdf', 'invoice-'.$second->id.'.pdf', 'manifest.csv'], $names);

        foreach ($names as $name) {
            $this->assertMatchesRegularExpression('/^(invoice-\d+\.pdf|manifest\.csv)$/', $name);
        }

        $manifest = (string) $archive->getFromName('manifest.csv');

        $this->assertStringContainsString('"\'=HYPERLINK', $manifest);
        $this->assertSame(hash('sha256', (string) $archive->getFromName('invoice-'.$first->id.'.pdf')), (string) $first->pdf_sha256);
        $this->assertStringContainsString((string) $first->pdf_sha256, $manifest);
    }

    public function test_the_tenant_data_export_lists_the_invoice_ledger_and_marks_deleted_pdfs(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenant, $otherManager] = $this->tenantWithMember(SystemRole::Manager);
        $stored = $this->storedInvoice($tenantId, $manager, 'a');
        $deleted = $this->storedInvoice($tenantId, $manager, 'b');
        $this->storedInvoice($otherTenant, $otherManager, 'c');
        DB::table('invoicing_invoices')->where('id', $deleted->id)->update(['pdf_deleted_at' => now()]);
        $source = $this->app->make(InvoicingTenantData::class);

        $export = $source->collectForTenant($tenantId);

        $this->assertInstanceOf(TenantPersonalDataSource::class, $source);
        $this->assertSame('invoicing_invoices', $export->source);
        $this->assertCount(2, $export->records);
        $byId = array_column($export->records, null, 'id');
        $this->assertTrue($byId[$stored->id]['pdf_stored']);
        $this->assertFalse($byId[$deleted->id]['pdf_stored']);
        $this->assertSame($stored->pdf_sha256, $byId[$stored->id]['pdf_sha256']);
        $this->assertSame($stored->gross_total, $byId[$stored->id]['gross_total']);
        $this->assertContains(InvoicingTenantData::class, array_map(static fn (object $tagged): string => $tagged::class, iterator_to_array($this->app->tagged(TenantPersonalDataSource::SOURCE_TAG), false)));
    }

    public function test_the_pruning_after_the_window_removes_the_exported_archives_too(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->storedInvoice($tenantId, $manager, 'a');
        $completedAt = $this->erase($tenantId, $manager);
        Artisan::call('ft:invoicing:export-tenant-pdfs', ['tenant' => (string) $tenantId]);
        Storage::disk('exports')->put('tenant-exports/'.$tenantId.'/unrelated.txt', 'keep');
        $pruner = $this->app->make(ExpiredTenantInvoicePdfPruner::class);

        $pruner->prune($completedAt->addDays(89));
        $this->assertCount(2, Storage::disk('exports')->files('tenant-exports/'.$tenantId));

        $pruner->prune($completedAt->addDays(90));
        $this->assertSame(['tenant-exports/'.$tenantId.'/unrelated.txt'], Storage::disk('exports')->files('tenant-exports/'.$tenantId));
        $this->assertSame(1, Invoice::withoutTenantScope()->where('tenant_id', $tenantId)->whereNotNull('pdf_deleted_at')->count());
    }

    private function assertRefused(int $tenantId, string $message): void
    {
        $this->assertSame(1, Artisan::call('ft:invoicing:export-tenant-pdfs', ['tenant' => (string) $tenantId]));
        $this->assertStringContainsString($message, Artisan::output());
        $this->assertSame([], Storage::disk('exports')->allFiles());
    }

    private function openArchive(string $contents): ZipArchive
    {
        $file = tempnam(sys_get_temp_dir(), 'ft-test-zip-');
        file_put_contents((string) $file, $contents);
        $archive = new ZipArchive;
        $this->assertTrue($archive->open((string) $file));
        $this->beforeApplicationDestroyed(static function () use ($file): void {
            @unlink((string) $file);
        });

        return $archive;
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\InvoicingOwn\Console\PruneOwnExports;
use FountainTrade\InvoicingOwn\Lifecycle\OwnInvoicingDataPurger;
use FountainTrade\InvoicingOwn\Models\OwnExport;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReadsOwnExports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class OwnExportLifecycleTest extends TestCase
{
    use ReadsOwnExports;
    use RefreshDatabase;

    public function test_the_prune_command_removes_only_the_expired_export_files(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-prune', ['2026-12-01']);
        $old = $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null));
        $fresh = $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_PDF_BUNDLE, 'date', '2026-12-01', '2026-12-01', null, null));
        $oldPath = (string) $old->file_path;
        $freshPath = (string) $fresh->file_path;
        DB::table('invoicing_own_exports')->where('id', $old->id)->update(['expires_at' => now()->subMinute()]);

        Artisan::call(PruneOwnExports::NAME);

        Storage::disk('s3')->assertMissing($oldPath);
        Storage::disk('s3')->assertExists($freshPath);
        $this->assertSame(OwnExport::EXPIRED, OwnExport::query()->findOrFail($old->id)->status);
        $this->assertNull(OwnExport::query()->findOrFail($old->id)->file_path);
        $this->assertSame(OwnExport::READY, OwnExport::query()->findOrFail($fresh->id)->status);
    }

    public function test_the_purger_removes_the_exports_and_their_files_of_the_given_tenant_only(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-purge', ['2026-12-01']);
        $export = $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null));
        $path = (string) $export->file_path;
        DB::table('invoicing_own_exports')->insert([
            'tenant_id' => $tenantId + 1000,
            'type' => OwnExport::TYPE_TAX_AUDIT,
            'status' => OwnExport::QUEUED,
            'requested_by' => $owner->id,
            'range_kind' => 'date',
            'range_from' => '2026-12-01',
            'range_to' => '2026-12-01',
            'created_at' => now(),
        ]);

        $this->assertGreaterThanOrEqual(1, $this->app->make(OwnInvoicingDataPurger::class)->purge($tenantId));

        $this->assertSame(0, DB::table('invoicing_own_exports')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('invoicing_own_exports')->where('tenant_id', $tenantId + 1000)->count());
        Storage::disk('s3')->assertMissing($path);
    }
}

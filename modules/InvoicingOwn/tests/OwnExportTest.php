<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\InvoicingOwn\Exports\ExportRefused;
use FountainTrade\InvoicingOwn\Jobs\GenerateOwnExport;
use FountainTrade\InvoicingOwn\Models\OwnExport;
use FountainTrade\InvoicingOwn\Providers\OwnIssuanceGate;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReadsOwnExports;
use FountainTrade\InvoicingOwn\Tests\Fakes\StaticCountryProfileRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

final class OwnExportTest extends TestCase
{
    use ReadsOwnExports;
    use RefreshDatabase;

    public function test_a_tax_audit_export_for_a_date_range_contains_the_documents_inside_the_closed_bounds(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $numbers = $this->issueDatedInvoices($tenantId, 'exp-date', ['2026-12-01', '2026-12-10', '2026-12-20']);

        $export = $this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-10', null, null);

        $this->assertSame(OwnExport::QUEUED, $export->status);
        Queue::assertPushed(GenerateOwnExport::class);

        $export = $this->buildExport($export);
        $entries = $this->zipEntries($export);
        $manifest = $this->manifestRows($entries['manifest.csv']);

        $this->assertSame(OwnExport::READY, $export->status);
        $this->assertSame([2, 0], [$export->document_count, $export->failed_count]);
        $this->assertCount(2, array_filter(array_keys($entries), static fn (string $name): bool => str_starts_with($name, 'invoices/')));
        $this->assertSame([$numbers[0], $numbers[1]], array_column(array_slice($manifest, 1), 1));
        $this->assertSame(hash('sha256', (string) Storage::disk('s3')->get((string) $export->file_path)), $export->file_sha256);
        $this->assertNotNull($export->expires_at);
    }

    public function test_a_tax_audit_export_for_a_number_range_includes_both_ends(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $numbers = $this->issueDatedInvoices($tenantId, 'exp-number', ['2026-12-01', '2026-12-02', '2026-12-03']);

        $export = $this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'number', $numbers[1], $numbers[2], null, null);
        $export = $this->buildExport($export);
        $manifest = $this->manifestRows($this->zipEntries($export)['manifest.csv']);

        $this->assertSame([$numbers[1], $numbers[2]], array_column(array_slice($manifest, 1), 1));
    }

    public function test_the_audit_xml_carries_the_private_buyer_data_only_while_the_switch_is_on(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-private', ['2026-12-01']);

        $with = $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null));
        $withXml = implode('', array_filter($this->zipEntries($with), static fn (string $name): bool => str_ends_with($name, '.xml'), ARRAY_FILTER_USE_KEY));

        config(['invoicing-own.exports.include_private_buyer_data' => false]);
        $without = $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null));
        $withoutXml = implode('', array_filter($this->zipEntries($without), static fn (string $name): bool => str_ends_with($name, '.xml'), ARRAY_FILTER_USE_KEY));

        $this->assertStringContainsString('Test Buyer', $withXml);
        $this->assertStringNotContainsString('Test Buyer', $withoutXml);
    }

    public function test_a_pdf_bundle_lists_the_stored_hash_of_every_document_and_the_hashes_match_the_files(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $numbers = $this->issueDatedInvoices($tenantId, 'exp-pdf', ['2026-12-01', '2026-12-02']);

        $export = $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_PDF_BUNDLE, 'date', '2026-12-01', '2026-12-02', null, null));
        $entries = $this->zipEntries($export);
        $rows = array_slice($this->manifestRows($entries['manifest.csv']), 1);

        $this->assertSame([2, 0], [$export->document_count, $export->failed_count]);
        $this->assertSame($numbers, array_column($rows, 1));

        foreach ($rows as $row) {
            $this->assertSame('ok', $row[6]);
            $this->assertSame($row[7], hash('sha256', $entries[(string) $row[0]]));
            $this->assertSame($row[7], (string) DB::table('invoicing_own_document_files')->join('invoicing_own_documents', 'invoicing_own_documents.id', '=', 'invoicing_own_document_files.document_id')->where('document_number', $row[1])->value('sha256'));
        }
    }

    public function test_a_tampered_stored_pdf_is_left_out_and_reported_in_the_manifest(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-tamper', ['2026-12-01']);
        Storage::disk('s3')->put((string) DB::table('invoicing_invoices')->whereNotNull('pdf_path')->value('pdf_path'), 'tampered');

        $export = $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_PDF_BUNDLE, 'date', '2026-12-01', '2026-12-01', null, null));
        $rows = array_slice($this->manifestRows($this->zipEntries($export)['manifest.csv']), 1);

        $this->assertSame([0, 1], [$export->document_count, $export->failed_count]);
        $this->assertSame('hash_mismatch', $rows[0][6]);
        $this->assertSame('', $rows[0][0]);
    }

    public function test_a_range_with_many_documents_is_exported_across_several_chunks(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-chunk', array_fill(0, 7, '2026-12-05'));
        config(['invoicing-own.exports.chunk_size' => 2]);

        $export = $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-05', '2026-12-05', null, null));

        $this->assertSame(7, $export->document_count);
        $this->assertCount(8, $this->zipEntries($export));
    }

    public function test_a_range_above_the_document_limit_fails_without_a_file(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-limit', ['2026-12-01', '2026-12-01']);
        config(['invoicing-own.exports.max_documents' => 1]);

        $export = $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null));

        $this->assertSame(OwnExport::FAILED, $export->status);
        $this->assertSame('too_many_documents', $export->error_code);
        $this->assertNull($export->file_path);
    }

    public function test_the_request_and_the_completion_are_audited_without_personal_data(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-audit', ['2026-12-01']);

        $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', '203.0.113.9', 'agent'));

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.export.requested')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.export.completed')->where('tenant_id', $tenantId)->count());
        $context = (string) DB::table('core_audit_logs')->where('action', 'invoicing-own.export.requested')->value('context');
        $this->assertStringNotContainsString('Test Buyer', $context);
        $this->assertStringNotContainsString('invoice@example.com', $context);
    }

    public function test_the_service_refuses_invalid_ranges_and_unknown_numbers(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $numbers = $this->issueDatedInvoices($tenantId, 'exp-invalid', ['2026-12-01', '2026-12-02']);

        foreach ([
            [OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-10', '2026-12-01', 'invalid_range'],
            [OwnExport::TYPE_TAX_AUDIT, 'date', '2026-02-30', '2026-03-01', 'invalid_range'],
            [OwnExport::TYPE_TAX_AUDIT, 'number', $numbers[1], $numbers[0], 'invalid_range'],
            [OwnExport::TYPE_TAX_AUDIT, 'number', 'NOPE-1', $numbers[0], 'number_not_found'],
            [OwnExport::TYPE_TAX_AUDIT, 'month', 'a', 'b', 'invalid_range'],
            ['bogus', 'date', '2026-12-01', '2026-12-02', 'invalid_type'],
        ] as [$type, $kind, $from, $to, $reason]) {
            try {
                $this->exports()->request($owner, $type, $kind, $from, $to, null, null);
                $this->fail('The export must be refused.');
            } catch (ExportRefused $refused) {
                $this->assertSame($reason, $refused->reason);
            }
        }

        $this->assertSame(0, OwnExport::query()->count());
    }

    public function test_only_one_export_of_a_type_can_be_in_progress_per_tenant(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-busy', ['2026-12-01']);
        $this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null);

        $this->exports()->request($owner, OwnExport::TYPE_PDF_BUNDLE, 'date', '2026-12-01', '2026-12-01', null, null);

        try {
            $this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null);
            $this->fail('A second audit export must be refused while the first is queued.');
        } catch (ExportRefused $refused) {
            $this->assertSame('export_in_progress', $refused->reason);
        }

        $this->assertSame(2, OwnExport::query()->count());
    }

    public function test_the_service_enforces_flag_package_and_permission_on_its_own(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-gate', ['2026-12-01']);
        $cashier = $this->memberOfTenant($tenantId, SystemRole::Cashier);

        $this->assertRefused('not_authorized', fn () => $this->exports()->request($cashier, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null));

        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantId, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantId);
        $this->assertRefused('package_not_entitled', fn () => $this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null));
        $this->assertSame(0, OwnExport::query()->count());
    }

    public function test_listing_the_exports_needs_the_flag_and_the_package_as_well(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-list', ['2026-12-01']);
        $this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null);
        $this->assertCount(1, $this->exports()->recent($owner));

        $this->disableFeature('invoicing-own.provider');
        $this->assertRefused('feature_disabled', fn () => $this->exports()->recent($owner));
        $this->enableFeature('invoicing-own.provider');

        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantId, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantId);
        $this->assertRefused('package_not_entitled', fn () => $this->exports()->recent($owner));
    }

    public function test_a_failed_write_to_the_disk_fails_the_export_instead_of_marking_it_ready(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-write', ['2026-12-01']);
        $failing = Mockery::mock(Storage::disk('s3'));
        $failing->shouldReceive('put')->once()->andReturn(false);
        Storage::set('s3', $failing);
        $export = $this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null);

        $export = $this->buildExport($export);

        $this->assertSame(OwnExport::FAILED, $export->status);
        $this->assertSame('generation_failed', $export->error_code);
        $this->assertNull($export->file_path);
        $this->assertNull($export->expires_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.export.failed')->where('tenant_id', $tenantId)->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing-own.export.completed')->count());
    }

    public function test_a_country_profile_without_an_audit_source_cannot_export_audit_data(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-nosource', ['2026-12-01']);
        $this->app->instance(InvoiceCountryProfileRegistry::class, new StaticCountryProfileRegistry([]));

        $this->assertRefused('audit_not_supported', fn () => $this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null));
    }

    private function assertRefused(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The export must be refused.');
        } catch (ExportRefused $refused) {
            $this->assertSame($reason, $refused->reason);
        }
    }
}

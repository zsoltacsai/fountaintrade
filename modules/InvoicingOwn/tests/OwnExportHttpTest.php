<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\InvoicingOwn\Models\OwnExport;
use FountainTrade\InvoicingOwn\Providers\OwnIssuanceGate;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReadsOwnExports;
use FountainTrade\InvoicingOwn\Tests\Fakes\StubCountryProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnExportHttpTest extends TestCase
{
    use ReadsOwnExports;
    use RefreshDatabase;

    public function test_every_export_route_is_not_found_while_the_flag_is_off(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->getJson(route('invoicing.own.exports.index'))->assertNotFound();
        $this->actingAs($owner)->postJson(route('invoicing.own.exports.store'), $this->payload())->assertNotFound();
        $this->actingAs($owner)->getJson(route('invoicing.own.exports.show', 1))->assertNotFound();
        $this->actingAs($owner)->get(route('invoicing.own.exports.download', 1))->assertNotFound();
        $this->actingAs($owner)->get(route('invoicing.own.guide.download'))->assertNotFound();
    }

    public function test_the_owner_requests_an_export_and_downloads_it_with_an_audit_trail(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-http', ['2026-12-01']);

        $response = $this->actingAs($owner)->postJson(route('invoicing.own.exports.store'), $this->payload());

        $response->assertStatus(202)->assertJsonPath('data.status', OwnExport::QUEUED)->assertJsonPath('data.downloadable', false);
        $id = (int) $response->json('data.id');
        $this->actingAs($owner)->get(route('invoicing.own.exports.download', $id))->assertStatus(409);

        $this->buildExport(OwnExport::query()->findOrFail($id));

        $this->actingAs($owner)->getJson(route('invoicing.own.exports.show', $id))->assertOk()->assertJsonPath('data.status', OwnExport::READY)->assertJsonPath('data.downloadable', true);
        $this->actingAs($owner)->getJson(route('invoicing.own.exports.index'))->assertOk()->assertJsonCount(1, 'data');
        $download = $this->actingAs($owner)->get(route('invoicing.own.exports.download', $id));
        $download->assertOk();
        $download->assertHeader('Content-Type', 'application/zip');
        $download->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $download->headers->get('Cache-Control'));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.export.downloaded')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_cashier_may_use_neither_the_exports_nor_the_guide(): void
    {
        [$tenantId] = $this->reportingTenant();
        $cashier = $this->memberOfTenant($tenantId, SystemRole::Cashier);

        $this->actingAs($cashier)->postJson(route('invoicing.own.exports.store'), $this->payload())->assertForbidden();
        $this->assertSame(0, OwnExport::query()->count());
        $this->actingAs($cashier)->postJson(route('invoicing.own.exports.store'), $this->payload(['type' => OwnExport::TYPE_PDF_BUNDLE]))->assertForbidden();
        $this->actingAs($cashier)->get(route('invoicing.own.guide.download'))->assertForbidden();
    }

    public function test_an_export_of_another_tenant_is_not_found_for_show_and_download(): void
    {
        [$tenantA, $reporter, $ownerA] = $this->reportingTenant();
        [$tenantB, $ownerB] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);
        $this->actAsTenant($tenantA);
        $this->issueDatedInvoices($tenantA, 'exp-foreign', ['2026-12-01']);
        $export = $this->exports()->request($ownerA, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null);
        $this->buildExport($export);

        $this->actAsTenant($tenantB);

        $this->actingAs($ownerB)->getJson(route('invoicing.own.exports.show', $export->id))->assertNotFound();
        $this->actingAs($ownerB)->get(route('invoicing.own.exports.download', $export->id))->assertNotFound();
        $this->actingAs($ownerB)->getJson(route('invoicing.own.exports.index'))->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing-own.export.downloaded')->count());
    }

    public function test_an_expired_export_cannot_be_downloaded(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-expired', ['2026-12-01']);
        $export = $this->buildExport($this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null));
        DB::table('invoicing_own_exports')->where('id', $export->id)->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($owner)->get(route('invoicing.own.exports.download', $export->id))->assertStatus(410);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing-own.export.downloaded')->count());
    }

    public function test_the_listing_is_refused_for_a_tenant_without_the_package(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->actingAs($owner)->getJson(route('invoicing.own.exports.index'))->assertOk();
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantId, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantId);

        $this->actingAs($owner)->getJson(route('invoicing.own.exports.index'))->assertForbidden();
    }

    public function test_the_store_validates_the_payload_and_reports_range_problems(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-validate', ['2026-12-01']);
        $url = route('invoicing.own.exports.store');

        $this->actingAs($owner)->postJson($url, ['type' => 'nonsense', 'range_kind' => 'date', 'from' => 'a', 'to' => 'b'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->actingAs($owner)->postJson($url, $this->payload(['from' => '2026-12-10', 'to' => '2026-12-01']))->assertUnprocessable()->assertJsonValidationErrors('export');
        $this->actingAs($owner)->postJson($url, $this->payload(['range_kind' => 'number', 'from' => 'NOPE-1', 'to' => 'NOPE-2']))->assertUnprocessable()->assertJsonValidationErrors('export');
        $this->assertSame(0, OwnExport::query()->count());
    }

    /**
     * @param  array<string, string>  $override
     * @return array<string, string>
     */
    private function payload(array $override = []): array
    {
        return array_merge(['type' => OwnExport::TYPE_TAX_AUDIT, 'range_kind' => 'date', 'from' => '2026-12-01', 'to' => '2026-12-31'], $override);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\InvoicingOwn\Models\OwnExport;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReadsOwnExports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnExportBuyerDataChoiceTest extends TestCase
{
    use ReadsOwnExports;
    use RefreshDatabase;

    public function test_the_listing_reports_the_configured_default_of_the_switch(): void
    {
        [, , $owner] = $this->reportingTenant();

        $this->actingAs($owner)->getJson(route('invoicing.own.exports.index'))
            ->assertOk()
            ->assertJsonPath('meta.include_private_buyer_data_default', true);

        config(['invoicing-own.exports.include_private_buyer_data' => false]);

        $this->actingAs($owner)->getJson(route('invoicing.own.exports.index'))
            ->assertOk()
            ->assertJsonPath('meta.include_private_buyer_data_default', false);
    }

    public function test_the_choice_of_the_request_overrides_the_configured_default(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-choice', ['2026-12-01']);
        config(['invoicing-own.exports.include_private_buyer_data' => true]);

        $response = $this->actingAs($owner)->postJson(route('invoicing.own.exports.store'), [
            'type' => OwnExport::TYPE_TAX_AUDIT,
            'range_kind' => 'date',
            'from' => '2026-12-01',
            'to' => '2026-12-01',
            'include_private_buyer_data' => false,
        ]);

        $response->assertStatus(202)->assertJsonPath('data.include_private_buyer_data', false);
        $export = $this->buildExport(OwnExport::query()->findOrFail((int) $response->json('data.id')));
        $xml = implode('', array_filter($this->zipEntries($export), static fn (string $name): bool => str_ends_with($name, '.xml'), ARRAY_FILTER_USE_KEY));

        $this->assertStringNotContainsString('Test Buyer', $xml);
        $this->assertFalse($export->include_private_buyer_data);
        $this->assertStringContainsString(
            '"include_private_buyer_data":false',
            (string) DB::table('core_audit_logs')->where('action', 'invoicing-own.export.requested')->value('context'),
        );
    }

    public function test_an_omitted_choice_takes_the_configured_default_and_keeps_it_when_the_config_changes_later(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-default', ['2026-12-01']);

        $export = $this->exports()->request($owner, OwnExport::TYPE_TAX_AUDIT, 'date', '2026-12-01', '2026-12-01', null, null);
        config(['invoicing-own.exports.include_private_buyer_data' => false]);
        $export = $this->buildExport($export);
        $xml = implode('', array_filter($this->zipEntries($export), static fn (string $name): bool => str_ends_with($name, '.xml'), ARRAY_FILTER_USE_KEY));

        $this->assertTrue($export->include_private_buyer_data);
        $this->assertStringContainsString('Test Buyer', $xml);
    }

    public function test_a_pdf_bundle_does_not_carry_the_choice(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-pdf-choice', ['2026-12-01']);

        $response = $this->actingAs($owner)->postJson(route('invoicing.own.exports.store'), [
            'type' => OwnExport::TYPE_PDF_BUNDLE,
            'range_kind' => 'date',
            'from' => '2026-12-01',
            'to' => '2026-12-01',
            'include_private_buyer_data' => false,
        ]);

        $response->assertStatus(202)->assertJsonPath('data.include_private_buyer_data', null);
    }

    public function test_a_choice_that_is_not_a_boolean_is_rejected(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueDatedInvoices($tenantId, 'exp-bad-choice', ['2026-12-01']);

        $this->actingAs($owner)->postJson(route('invoicing.own.exports.store'), [
            'type' => OwnExport::TYPE_TAX_AUDIT,
            'range_kind' => 'date',
            'from' => '2026-12-01',
            'to' => '2026-12-01',
            'include_private_buyer_data' => 'maybe',
        ])->assertStatus(422)->assertJsonValidationErrors('include_private_buyer_data');

        $this->assertSame(0, OwnExport::query()->count());
    }
}

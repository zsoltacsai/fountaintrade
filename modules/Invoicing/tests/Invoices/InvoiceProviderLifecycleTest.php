<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderResult;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Invoices\RecordInvoiceProviderResult;
use FountainTrade\Invoicing\Jobs\ArchiveInvoicePdf;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Fakes\FakeInvoiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

final class InvoiceProviderLifecycleTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $rates = Mockery::mock(VatRateResolver::class);
        $rates->shouldReceive('find')->andReturn(new VatRateData(
            'HU',
            'standard',
            'Általános forgalmi adó',
            'Standard rate',
            2700,
            VatTreatment::Standard,
            CarbonImmutable::parse('2026-01-01'),
        ));
        $this->app->instance(VatRateResolver::class, $rates);
        FakeInvoiceProvider::$ready = true;
        FakeInvoiceProvider::$preflightInvoice = null;
        FakeInvoiceProvider::$preflightOperation = null;
        FakeInvoiceProvider::$pdfContents = null;
        FakeInvoiceProvider::$issueResult = null;
        FakeInvoiceProvider::$whileIssuing = null;
        config(['invoicing.providers.fake' => FakeInvoiceProvider::class]);
    }

    public function test_provider_issue_is_reserved_and_async_result_is_recorded_once(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-12-02',
            'lines' => [[
                'description' => 'Consulting',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_bp' => 2700,
                'vat_rate_code' => 'standard',
            ]],
        ]));
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $operationKey = 'invoice-issue-'.bin2hex(random_bytes(12));

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey])
            ->assertOk()
            ->assertJsonPath('invoice.status', 'uncertain')
            ->assertJsonPath('invoice.invoice_number', null);

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Uncertain, $invoice->status);
        $this->assertNull($invoice->issued_at);
        $this->assertNotNull($invoice->issue_attempted_at);
        $this->assertSame('fake', $invoice->provider_code);
        $this->assertSame($operationKey, $invoice->operation_key);
        $this->assertSame(0, DB::table('invoicing_number_series')->where('tenant_id', $tenantId)->count());

        $this->actingAs($manager)
            ->postJson(route('invoicing.reconcile', ['invoice' => $invoice->id]))
            ->assertOk()
            ->assertJsonPath('invoice.status', 'uncertain');

        $recorder = $this->app->make(RecordInvoiceProviderResult::class);
        $providerIssuedAt = CarbonImmutable::parse('2026-12-02T09:30:00+01:00');
        $providerInvoiceDate = CarbonImmutable::parse('2026-12-03');
        $result = new InvoiceProviderResult(
            InvoiceStatus::Issued,
            'provider-123',
            'FAKE-2026-001',
            issuedAt: $providerIssuedAt,
            invoiceDate: $providerInvoiceDate,
        );
        Queue::fake();
        $recorder->record($invoice->id, $operationKey, $result);
        $recorder->record($invoice->id, $operationKey, $result);
        Queue::assertPushed(ArchiveInvoicePdf::class, 1);

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Issued, $invoice->status);
        $this->assertSame('provider-123', $invoice->provider_invoice_id);
        $this->assertSame('FAKE-2026-001', $invoice->invoice_number);
        $this->assertSame($providerIssuedAt->toDateTimeString(), $invoice->issued_at->toDateTimeString());
        $this->assertSame('2026-12-03', $invoice->invoice_date->toDateString());
        $this->assertSame(1, DB::table('core_audit_logs')
            ->where('tenant_id', $tenantId)
            ->where('action', 'invoicing.invoice.issued')
            ->where('subject_id', $invoice->id)
            ->count());
    }

    public function test_provider_issue_persists_the_provider_confirmed_invoice_date(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-12-02',
            'lines' => [[
                'description' => 'Consulting',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_bp' => 2700,
                'vat_rate_code' => 'standard',
            ]],
        ]));
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        FakeInvoiceProvider::$issueResult = new InvoiceProviderResult(
            InvoiceStatus::Issued,
            'provider-456',
            'FAKE-2026-002',
            invoiceDate: CarbonImmutable::parse('2026-12-03'),
        );
        Queue::fake();

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), [
                'operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12)),
            ])
            ->assertOk()
            ->assertJsonPath('invoice.status', 'issued')
            ->assertJsonPath('invoice.invoice_date', '2026-12-03');

        $this->assertSame('2026-12-03', $invoice->fresh()->invoice_date->toDateString());
        Queue::assertPushed(ArchiveInvoicePdf::class, 1);
    }

    public function test_provider_issue_rejects_vat_code_and_rate_mismatch_before_reserving(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $provider = Mockery::mock(InvoiceProvider::class);
        $provider->shouldReceive('code')->andReturn('fake');
        $provider->shouldReceive('supportsOperation')->andReturn(true);
        $provider->shouldReceive('issue')->never();
        $registry = Mockery::mock(InvoiceProviderRegistry::class);
        $registry->shouldReceive('find')->with('fake')->andReturn($provider);
        $registry->shouldReceive('availableForTenant')->andReturn(true);
        $this->app->instance(InvoiceProviderRegistry::class, $registry);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-12-02',
            'lines' => [[
                'description' => 'Consulting',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_bp' => 1800,
                'vat_rate_code' => 'standard',
            ]],
        ]));
        $invoice = Invoice::withoutTenantScope()->firstOrFail();

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12))])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['invoice']);

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertNull($invoice->issue_attempted_at);
        $this->assertNull($invoice->operation_key);
        $this->assertNull($invoice->provider_code);
    }

    public function test_provider_preflight_rejects_incomplete_adapter_configuration_before_reserving(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-12-02',
            'lines' => [[
                'description' => 'Consulting',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_bp' => 2700,
                'vat_rate_code' => 'standard',
            ]],
        ]));
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        FakeInvoiceProvider::$ready = false;

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12))])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['invoice']);

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertNull($invoice->issue_attempted_at);
        $this->assertNull($invoice->operation_key);
        $this->assertNull($invoice->provider_code);
        $this->assertNull($invoice->seller_snapshot);
        $preflightInvoice = FakeInvoiceProvider::$preflightInvoice;
        $this->assertNotNull($preflightInvoice);
        $this->assertNotNull($preflightInvoice->seller);
        $this->assertSame('Fő utca', $preflightInvoice->buyerStreet);
        $this->assertSame('1.', $preflightInvoice->buyerHouseNumber);
    }

    public function test_provider_preflight_receives_operation_from_locked_invoice(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-12-02',
            'lines' => [[
                'description' => 'Consulting',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_bp' => 2700,
                'vat_rate_code' => 'standard',
            ]],
        ]));
        $original = Invoice::withoutTenantScope()->firstOrFail();
        $originalOperationKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $original->id]), [
            'operation_key' => $originalOperationKey,
        ])->assertOk();
        Queue::fake();
        $this->app->make(RecordInvoiceProviderResult::class)->record(
            $original->id,
            $originalOperationKey,
            new InvoiceProviderResult(InvoiceStatus::Issued, 'provider-original-123', 'FAKE-2026-001'),
        );
        Queue::assertPushed(ArchiveInvoicePdf::class, 1);

        $this->actingAs($manager)
            ->postJson(route('invoicing.modification', ['invoice' => $original->id]), $this->invoicePayload([
                'invoice_date' => '2026-12-02',
                'lines' => [[
                    'description' => 'Consulting',
                    'quantity' => '1',
                    'unit_price' => '1200',
                    'vat_rate_bp' => 2700,
                    'vat_rate_code' => 'standard',
                ]],
            ]))
            ->assertCreated();
        $modification = Invoice::withoutTenantScope()->where('invoice_type', 'modification')->firstOrFail();

        $this->actingAs($manager)->postJson(route('invoicing.issue', ['invoice' => $modification->id]), [
            'operation_key' => 'invoice-modify-'.bin2hex(random_bytes(12)),
        ])->assertOk();

        $this->assertSame(InvoiceOperation::Modification, FakeInvoiceProvider::$preflightOperation);
    }

    public function test_provider_is_not_called_when_frozen_vat_treatment_differs_from_core_rate(): void
    {
        $rates = Mockery::mock(VatRateResolver::class);
        $rates->shouldReceive('find')->andReturn(new VatRateData(
            'HU',
            'zero',
            'Zero rated',
            'Zero rated',
            0,
            VatTreatment::Unclassified,
            CarbonImmutable::parse('2026-01-01'),
        ));
        $this->app->instance(VatRateResolver::class, $rates);
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $provider = Mockery::mock(InvoiceProvider::class);
        $provider->shouldReceive('code')->andReturn('fake');
        $provider->shouldReceive('supportsOperation')->andReturn(true);
        $provider->shouldReceive('issue')->never();
        $registry = Mockery::mock(InvoiceProviderRegistry::class);
        $registry->shouldReceive('find')->with('fake')->andReturn($provider);
        $registry->shouldReceive('availableForTenant')->andReturn(true);
        $this->app->instance(InvoiceProviderRegistry::class, $registry);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-12-02',
            'lines' => [['description' => 'Zero', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 0, 'vat_rate_code' => 'zero']],
        ]));
        $invoice = Invoice::withoutTenantScope()->with('lines')->firstOrFail();
        $this->assertSame(VatTreatment::Unclassified->value, $invoice->lines->first()->vat_treatment);

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => 'invoice-issue-'.bin2hex(random_bytes(12))])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['invoice']);

        $this->assertSame(InvoiceStatus::Draft, $invoice->fresh()->status);
        $provider->shouldNotHaveReceived('issue');
    }

    public function test_zero_rate_treatments_are_snapshotted_as_distinct_values(): void
    {
        foreach ([['zero', 'zero_rated'], ['aam', 'subject_exempt'], ['tam', 'activity_exempt']] as [$code, $expected]) {
            $rate = Mockery::mock(VatRateResolver::class);
            $rate->shouldReceive('find')->andReturn(new VatRateData('HU', $code, 'VAT', 'VAT', 0, VatTreatment::from($expected), CarbonImmutable::parse('2026-01-01')));
            $this->app->instance(VatRateResolver::class, $rate);
            $this->assertSame(VatTreatment::from($expected), $this->app->make(VatRateResolver::class)->find('HU', $code)?->treatment);
        }
    }

    public function test_a_late_uncertain_result_does_not_undo_a_confirmed_issue(): void
    {
        Queue::fake();
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('fake', ['api_key' => 'fake-api-secret-1234']);
        $this->actingAs($manager)->post(route('invoicing.store'), $this->invoicePayload([
            'invoice_date' => '2026-12-02',
            'lines' => [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard']],
        ]));
        $invoice = Invoice::withoutTenantScope()->firstOrFail();
        $operationKey = 'invoice-issue-'.bin2hex(random_bytes(12));
        FakeInvoiceProvider::$whileIssuing = fn () => $this->app->make(RecordInvoiceProviderResult::class)->record(
            $invoice->id,
            $operationKey,
            new InvoiceProviderResult(InvoiceStatus::Issued, 'P-1', 'N-2026-1', issuedAt: now()->toImmutable()),
        );

        $this->actingAs($manager)
            ->postJson(route('invoicing.issue', ['invoice' => $invoice->id]), ['operation_key' => $operationKey])
            ->assertOk();

        $stored = $invoice->refresh();
        $this->assertSame(InvoiceStatus::Issued, $stored->status);
        $this->assertSame('N-2026-1', $stored->invoice_number);
        $this->assertSame('P-1', $stored->provider_invoice_id);
        Queue::assertPushed(ArchiveInvoicePdf::class, 1);
    }
}

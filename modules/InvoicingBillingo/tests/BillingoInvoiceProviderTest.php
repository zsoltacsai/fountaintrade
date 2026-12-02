<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use App\Modules\ModuleManager;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingBillingo\Providers\BillingoInvoiceProvider;
use FountainTrade\InvoicingBillingo\Providers\InvoicingBillingoServiceProvider;
use FountainTrade\InvoicingBillingo\Providers\UnsupportedInvoiceData;
use FountainTrade\InvoicingBillingo\Services\BillingoDocumentMapper;
use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BillingoInvoiceProviderTest extends TestCase
{
    use Concerns\InteractsWithBillingoTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_billingo_module_manifest_and_composer_package_are_consistent(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('invoicing-billingo'));
        $this->assertSame('2.0.0', $modules->get('invoicing-billingo')->version);

        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-invoicing-billingo', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }

    public function test_billingo_provider_is_not_selectable_until_the_contract_is_complete(): void
    {
        $provider = $this->app->make(BillingoInvoiceProvider::class);

        $this->assertSame('billingo', $provider->code());
        $this->assertInstanceOf(InvoicingBillingoServiceProvider::class, $this->app->getProvider(InvoicingBillingoServiceProvider::class));
        $this->assertArrayNotHasKey('billingo', config('invoicing.providers', []));
    }

    public function test_preflight_validates_tenant_mappings_and_core_vat_treatment_without_provider_requests(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $invoice = $this->issueableInvoice($tenantId, InvoiceStatus::Draft);
        $mappings = $this->app->make(BillingoTenantMappingDirectory::class);
        $mappings->saveSettings('101', '202');
        $mappings->mapBuyer($invoice, '303');
        $mappings->mapVatRate('HU_STANDARD', 2700, '27%');
        $resolver = \Mockery::mock(VatRateResolver::class);
        $resolver->shouldReceive('find')->once()->andReturn(new VatRateData(
            'HU',
            'HU_STANDARD',
            'Általános kulcs',
            'Standard rate',
            2700,
            VatTreatment::Standard,
            CarbonImmutable::parse('2026-01-01'),
        ));
        $this->app->instance(VatRateResolver::class, $resolver);

        $ready = $this->app->make(BillingoInvoiceProvider::class)->isLocallyReady(
            $invoice,
            InvoiceOperation::Issue,
            null,
            $this->credentials(),
        );

        $this->assertTrue($ready);
        Http::assertNothingSent();
    }

    public function test_preflight_fails_closed_when_tenant_mapping_is_incomplete(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $invoice = $this->issueableInvoice($tenantId, InvoiceStatus::Draft);

        $ready = $this->app->make(BillingoInvoiceProvider::class)->isLocallyReady(
            $invoice,
            InvoiceOperation::Issue,
            null,
            $this->credentials(),
        );

        $this->assertFalse($ready);
        Http::assertNothingSent();
    }

    public function test_document_mapper_uses_explicit_tenant_mappings_without_inventing_an_invoice_date(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $invoice = $this->issueableInvoice($tenantId);
        $mappings = $this->app->make(BillingoTenantMappingDirectory::class);
        $mappings->saveSettings('101', '202');
        $mappings->mapBuyer($invoice, '303');
        $mappings->mapVatRate('HU_STANDARD', 2700, '27%');

        $payload = $this->app->make(BillingoDocumentMapper::class)->map($invoice, 'operation-key-mapping-123456');

        $this->assertSame('operation-key-mapping-123456', $payload['vendor_id']);
        $this->assertSame(303, $payload['partner_id']);
        $this->assertSame(101, $payload['block_id']);
        $this->assertSame(202, $payload['bank_account_id']);
        $this->assertSame('wire_transfer', $payload['payment_method']);
        $this->assertSame('27%', $payload['items'][0]['vat']);
        $this->assertSame('net', $payload['items'][0]['unit_price_type']);
        $this->assertArrayNotHasKey('invoice_date', $payload);
        Http::assertNothingSent();
    }

    public function test_connection_check_uses_tenant_api_key_and_validates_the_response(): void
    {
        Http::fake([
            'https://api.billingo.hu/v3/documents?per_page=1' => Http::response(['data' => [], 'total' => 0], 200),
        ]);

        $provider = $this->app->make(BillingoInvoiceProvider::class);

        $this->assertTrue($provider->testConnection($this->credentials()));
        Http::assertSent(static fn (ClientRequest $request): bool => $request->hasHeader('X-API-KEY', 'test-api-key'));
    }

    public function test_connection_check_fails_when_billingo_rejects_the_tenant_key(): void
    {
        Http::fake(['*' => Http::response([], 401)]);

        $this->assertFalse($this->app->make(BillingoInvoiceProvider::class)->testConnection($this->credentials()));
    }

    public function test_reconciliation_uses_the_operation_key_and_only_accepts_issued_documents(): void
    {
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/operation-key-12345678' => Http::response([
                'id' => 42,
                'invoice_number' => 'FT-2026-42',
                'type' => 'invoice',
                'cancelled' => false,
                'invoice_date' => '2026-12-03',
            ], 200),
        ]);

        $result = $this->app->make(BillingoInvoiceProvider::class)->reconcile(
            $this->invoice(),
            $this->credentials(),
            'operation-key-12345678',
        );

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('42', $result->providerInvoiceId);
        $this->assertSame('FT-2026-42', $result->invoiceNumber);
        $this->assertSame('2026-12-03', $result->invoiceDate?->toDateString());
        Http::assertSent(static fn (ClientRequest $request): bool => str_ends_with($request->url(), '/documents/vendor/operation-key-12345678'));
    }

    public function test_reconciliation_requires_a_valid_provider_invoice_date(): void
    {
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/missing-date-operation' => Http::response([
                'id' => 45,
                'invoice_number' => 'FT-2026-45',
                'type' => 'invoice',
                'cancelled' => false,
            ], 200),
            'https://api.billingo.hu/v3/documents/vendor/invalid-date-operation' => Http::response([
                'id' => 46,
                'invoice_number' => 'FT-2026-46',
                'type' => 'invoice',
                'cancelled' => false,
                'invoice_date' => '2026-02-31',
            ], 200),
        ]);
        $provider = $this->app->make(BillingoInvoiceProvider::class);

        $missing = $provider->reconcile($this->invoice(), $this->credentials(), 'missing-date-operation');
        $invalid = $provider->reconcile($this->invoice(), $this->credentials(), 'invalid-date-operation');

        $this->assertSame(InvoiceStatus::Uncertain, $missing->status);
        $this->assertSame(InvoiceStatus::Uncertain, $invalid->status);
        $this->assertSame('invalid_invoice_date', $missing->messageCode);
        $this->assertSame('invalid_invoice_date', $invalid->messageCode);
        $this->assertNull($missing->invoiceNumber);
        $this->assertNull($invalid->invoiceNumber);
    }

    public function test_reconciliation_remains_uncertain_when_the_document_is_missing_or_not_issued(): void
    {
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/missing-operation-123456' => Http::response([], 404),
            'https://api.billingo.hu/v3/documents/vendor/draft-operation-123456' => Http::response([
                'id' => 43,
                'invoice_number' => 'DRAFT-43',
                'type' => 'draft',
                'cancelled' => false,
            ], 200),
        ]);

        $provider = $this->app->make(BillingoInvoiceProvider::class);

        $missing = $provider->reconcile($this->invoice(), $this->credentials(), 'missing-operation-123456');
        $draft = $provider->reconcile($this->invoice(), $this->credentials(), 'draft-operation-123456');

        $this->assertSame(InvoiceStatus::Uncertain, $missing->status);
        $this->assertSame(InvoiceStatus::Uncertain, $draft->status);
        $this->assertSame('document_not_found', $missing->messageCode);
        $this->assertSame('document_not_issued', $draft->messageCode);
    }

    public function test_reconciliation_stays_uncertain_when_the_provider_document_type_does_not_match(): void
    {
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/operation-type-mismatch' => Http::response([
                'id' => 44,
                'invoice_number' => 'MOD-44',
                'type' => 'modification',
                'cancelled' => false,
            ], 200),
        ]);

        $result = $this->app->make(BillingoInvoiceProvider::class)->reconcile(
            $this->invoice(),
            $this->credentials(),
            'operation-type-mismatch',
        );

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('document_type_mismatch', $result->messageCode);
        $this->assertSame('44', $result->providerInvoiceId);
        $this->assertNull($result->invoiceNumber);
    }

    public function test_issue_is_disabled_before_validation_or_network_until_the_document_contract_is_complete(): void
    {
        Http::fake();
        $provider = $this->app->make(BillingoInvoiceProvider::class);

        try {
            $provider->issue($this->invoice(), $this->credentials(), 'operation-key-12345678');
            $this->fail('Expected disabled provider issue.');
        } catch (UnsupportedInvoiceData $exception) {
            $this->assertSame(['provider_issue_disabled_until_invoice_date_and_seller_snapshot_are_supported'], $exception->missingFields);
        }

        $this->assertFalse($provider->supportsOperation(InvoiceOperation::Issue));
        Http::assertNothingSent();
    }

    public function test_modification_reuses_the_original_provider_document_id_from_the_invoice_snapshot(): void
    {
        Http::fake();
        $provider = $this->app->make(BillingoInvoiceProvider::class);
        $invoice = new InvoiceData(
            id: 2,
            tenantId: 10,
            status: InvoiceStatus::Draft,
            buyerName: 'Test Buyer',
            buyerTaxNumber: null,
            buyerCountryCode: 'HU',
            buyerPostalCode: '6720',
            buyerCity: 'Szeged',
            buyerAddressLine: 'Test utca 1.',
            currencyCode: 'HUF',
            netTotal: 1000,
            vatTotal: 270,
            grossTotal: 1270,
            note: null,
            actorId: 1,
            createdAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            updatedAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            lines: [],
            type: InvoiceType::Modification,
            originalInvoiceId: 1,
            providerCode: 'billingo',
        );
        $original = new InvoiceData(
            id: 1,
            tenantId: 10,
            status: InvoiceStatus::Issued,
            buyerName: 'Test Buyer',
            buyerTaxNumber: null,
            buyerCountryCode: 'HU',
            buyerPostalCode: '6720',
            buyerCity: 'Szeged',
            buyerAddressLine: 'Test utca 1.',
            currencyCode: 'HUF',
            netTotal: 1000,
            vatTotal: 270,
            grossTotal: 1270,
            note: null,
            actorId: 1,
            createdAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            updatedAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            lines: [],
            providerCode: 'billingo',
            providerInvoiceId: '42',
        );

        try {
            $provider->requestModification($invoice, $original, $this->credentials(), 'operation-key-12345678');
            $this->fail('Expected unsupported invoice data.');
        } catch (UnsupportedInvoiceData $exception) {
            $this->assertContains('partner_id', $exception->missingFields);
            $this->assertNotContains('original_provider_document_id', $exception->missingFields);
        }

        Http::assertNothingSent();
    }

    public function test_pdf_download_and_online_szamla_status_use_provider_document_id(): void
    {
        Http::fake([
            'https://api.billingo.hu/v3/documents/42/download' => Http::response('%PDF-test', 200, ['Content-Type' => 'application/pdf']),
            'https://api.billingo.hu/v3/documents/42/online-szamla' => Http::response([
                'status' => 'done',
                'seller_tax_number' => 'secret-tax-number',
            ], 200),
        ]);

        $provider = $this->app->make(BillingoInvoiceProvider::class);

        $this->assertSame('%PDF-test', $provider->fetchPdf('42', $this->credentials()));
        $this->assertSame(['status' => 'done'], $provider->onlineSzamlaStatus('42', $this->credentials()));
        $this->assertNull($provider->fetchPdf('../42', $this->credentials()));
        $this->assertNull($provider->onlineSzamlaStatus('../42', $this->credentials()));
    }

    private function credentials(): InvoiceProviderCredentials
    {
        return new InvoiceProviderCredentials('billingo', ['api_key' => 'test-api-key']);
    }

    private function invoice(): InvoiceData
    {
        return new InvoiceData(
            id: 1,
            tenantId: 10,
            status: InvoiceStatus::Uncertain,
            buyerName: 'Test Buyer',
            buyerTaxNumber: null,
            buyerCountryCode: 'HU',
            buyerPostalCode: '6720',
            buyerCity: 'Szeged',
            buyerAddressLine: 'Test utca 1.',
            currencyCode: 'HUF',
            netTotal: 1000,
            vatTotal: 270,
            grossTotal: 1270,
            note: null,
            actorId: 1,
            createdAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            updatedAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            lines: [new InvoiceLineData(1, 'Test line', '1', 1000, 2700, 1000, 270, 1270)],
            type: InvoiceType::Normal,
        );
    }

    private function issueableInvoice(int $tenantId, InvoiceStatus $status = InvoiceStatus::Uncertain): InvoiceData
    {
        return new InvoiceData(
            id: 1,
            tenantId: $tenantId,
            status: $status,
            buyerName: 'Test Buyer',
            buyerTaxNumber: '12345678-1-42',
            buyerCountryCode: 'HU',
            buyerPostalCode: '6720',
            buyerCity: 'Szeged',
            buyerAddressLine: 'Test utca 1.',
            currencyCode: 'HUF',
            netTotal: 1000,
            vatTotal: 270,
            grossTotal: 1270,
            note: 'Issue note',
            actorId: 1,
            createdAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            updatedAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            lines: [new InvoiceLineData(1, 'Test line', '1', 1000, 2700, 1000, 270, 1270, 'db', 'HU_STANDARD', VatTreatment::Standard)],
            type: InvoiceType::Normal,
            seller: new InvoiceSellerSnapshot('Invoice Store Ltd.', null, 'company', '12345678-2-42', null, null, null, null, 'general', 'HU', '6720', 'Szeged', 'Test utca 1.', 'Test utca', '1', null, null, null, null, null, null, 'wire_transfer', 8),
            fulfillmentDate: CarbonImmutable::parse('2026-12-01'),
            dueDate: CarbonImmutable::parse('2026-12-08'),
            paymentMethod: 'transfer',
            languageCode: 'hu',
            invoiceDate: CarbonImmutable::parse('2026-12-01'),
            buyerStreet: 'Test utca',
            buyerHouseNumber: '1',
            providerCode: 'billingo',
        );
    }
}

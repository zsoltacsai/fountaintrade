<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use App\Modules\ModuleManager;
use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingBillingo\Providers\BillingoInvoiceProvider;
use FountainTrade\InvoicingBillingo\Providers\InvoicingBillingoServiceProvider;
use FountainTrade\InvoicingBillingo\Providers\UnsupportedInvoiceData;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BillingoInvoiceProviderTest extends TestCase
{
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
        Http::assertSent(static fn (ClientRequest $request): bool => str_ends_with($request->url(), '/documents/vendor/operation-key-12345678'));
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

    public function test_issue_fails_closed_without_sending_a_request_when_required_data_is_unavailable(): void
    {
        Http::fake();
        $provider = $this->app->make(BillingoInvoiceProvider::class);

        try {
            $provider->issue($this->invoice(), $this->credentials(), 'operation-key-12345678');
            $this->fail('Expected unsupported invoice data.');
        } catch (UnsupportedInvoiceData $exception) {
            $this->assertContains('partner_id', $exception->missingFields);
            $this->assertContains('line_unit', $exception->missingFields);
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
}

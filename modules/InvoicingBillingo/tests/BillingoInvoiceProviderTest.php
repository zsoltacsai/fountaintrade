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
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingBillingo\Client\BillingoApiException;
use FountainTrade\InvoicingBillingo\Providers\BillingoInvoiceProvider;
use FountainTrade\InvoicingBillingo\Providers\InvoicingBillingoServiceProvider;
use FountainTrade\InvoicingBillingo\Providers\UnsupportedInvoiceData;
use FountainTrade\InvoicingBillingo\Services\BillingoDocumentMapper;
use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use FountainTrade\InvoicingBillingo\Tests\Fixtures\BillingoResponses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BillingoInvoiceProviderTest extends TestCase
{
    use Concerns\InteractsWithBillingoTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableFeature('invoicing-billingo.provider');
        config(['invoicing-billingo.installation_id' => 'test-installation']);
        Http::preventStrayRequests();
    }

    public function test_billingo_module_manifest_and_composer_package_are_consistent(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('invoicing-billingo'));
        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $modules->get('invoicing-billingo')->version);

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

    public function test_the_provider_is_registered_only_when_the_issuance_switch_is_on(): void
    {
        $serviceProvider = $this->app->getProvider(InvoicingBillingoServiceProvider::class);
        assert($serviceProvider instanceof InvoicingBillingoServiceProvider);

        config(['invoicing-billingo.issuance_enabled' => false, 'invoicing.providers' => []]);
        $serviceProvider->boot();
        $this->assertArrayNotHasKey('billingo', config('invoicing.providers'));

        config(['invoicing-billingo.issuance_enabled' => true]);
        $serviceProvider->boot();
        $this->assertSame(BillingoInvoiceProvider::class, config('invoicing.providers.billingo'));
        $this->assertTrue($this->app->make(BillingoInvoiceProvider::class)->supportsOperation(InvoiceOperation::Issue));
    }

    public function test_issuance_stays_closed_unless_the_environment_switch_enables_it(): void
    {
        $this->assertFalse(config('invoicing-billingo.issuance_enabled'));
        $this->assertFalse($this->app->make(BillingoInvoiceProvider::class)->supportsOperation(InvoiceOperation::Issue));

        $moduleDefaults = require dirname(__DIR__).'/config/invoicing-billingo.php';
        $this->assertFalse($moduleDefaults['issuance_enabled']);
    }

    public function test_preflight_fails_closed_until_the_seller_profile_is_verified(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $invoice = $this->issueableInvoice($tenantId, InvoiceStatus::Draft, CarbonImmutable::today('Europe/Budapest'));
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

        $this->assertFalse($ready);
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

        $this->assertSame($this->app->make(BillingoTenantMappingDirectory::class)->vendorIdFor($invoice->tenantId, 'operation-key-mapping-123456'), $payload['vendor_id']);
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

    public function test_reconciliation_uses_the_tenant_scoped_vendor_reference_and_checks_the_date(): void
    {
        $invoice = $this->mappedInvoice();
        $vendorId = $this->vendorId($invoice);
        $invoiceDate = CarbonImmutable::today('Europe/Budapest')->toDateString();
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/'.$vendorId => Http::response(BillingoResponses::matching($invoice, [
                'id' => 42,
                'invoice_number' => 'FT-2026-42',
                'type' => 'invoice',
                'cancelled' => false,
                'invoice_date' => $invoiceDate,
            ]), 200),
        ]);

        $result = $this->app->make(BillingoInvoiceProvider::class)->reconcile(
            $invoice,
            $this->credentials(),
            'operation-key-12345678',
        );

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('42', $result->providerInvoiceId);
        $this->assertSame('FT-2026-42', $result->invoiceNumber);
        $this->assertSame($invoiceDate, $result->invoiceDate?->toDateString());
        Http::assertSent(static fn (ClientRequest $request): bool => str_ends_with($request->url(), '/documents/vendor/'.$vendorId));
    }

    public function test_reconciliation_requires_a_valid_provider_invoice_date(): void
    {
        $missingDateInvoice = $this->invoice(21);
        $invalidDateInvoice = $this->invoice(22);
        $missingDateVendorId = $this->vendorId($missingDateInvoice);
        $invalidDateVendorId = $this->vendorId($invalidDateInvoice);
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/'.$missingDateVendorId => Http::response([
                'id' => 45,
                'invoice_number' => 'FT-2026-45',
                'type' => 'invoice',
                'cancelled' => false,
            ], 200),
            'https://api.billingo.hu/v3/documents/vendor/'.$invalidDateVendorId => Http::response([
                'id' => 46,
                'invoice_number' => 'FT-2026-46',
                'type' => 'invoice',
                'cancelled' => false,
                'invoice_date' => '2026-02-31',
            ], 200),
        ]);
        $provider = $this->app->make(BillingoInvoiceProvider::class);

        $missing = $provider->reconcile($missingDateInvoice, $this->credentials(), 'missing-date-operation');
        $invalid = $provider->reconcile($invalidDateInvoice, $this->credentials(), 'invalid-date-operation');

        $this->assertSame(InvoiceStatus::Uncertain, $missing->status);
        $this->assertSame(InvoiceStatus::Uncertain, $invalid->status);
        $this->assertSame('invalid_invoice_date', $missing->messageCode);
        $this->assertSame('invalid_invoice_date', $invalid->messageCode);
        $this->assertNull($missing->invoiceNumber);
        $this->assertNull($invalid->invoiceNumber);
    }

    public function test_reconciliation_reports_a_missing_document_as_rejected_and_keeps_an_unissued_document_uncertain(): void
    {
        $missingInvoice = $this->invoice(31);
        $draftInvoice = $this->invoice(32);
        $missingVendorId = $this->vendorId($missingInvoice);
        $draftVendorId = $this->vendorId($draftInvoice);
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/'.$missingVendorId => Http::response([], 404),
            'https://api.billingo.hu/v3/documents/vendor/'.$this->app->make(BillingoTenantMappingDirectory::class)->legacyVendorIdForInvoice($missingInvoice) => Http::response([], 404),
            'https://api.billingo.hu/v3/documents/vendor/'.$draftVendorId => Http::response([
                'id' => 43,
                'invoice_number' => 'DRAFT-43',
                'type' => 'draft',
                'cancelled' => false,
            ], 200),
        ]);

        $provider = $this->app->make(BillingoInvoiceProvider::class);

        $draft = $provider->reconcile($draftInvoice, $this->credentials(), 'draft-operation-123456');

        try {
            $provider->reconcile($missingInvoice, $this->credentials(), 'missing-operation-123456');
            $this->fail('Expected the missing document to be reported as a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('document_not_found', $rejection->reason);
            $this->assertSame(404, $rejection->httpStatus);
        }

        $this->assertSame(InvoiceStatus::Uncertain, $draft->status);
        $this->assertSame('document_not_issued', $draft->messageCode);
    }

    public function test_reconciliation_stays_uncertain_when_the_provider_document_type_does_not_match(): void
    {
        $invoice = $this->invoice();
        $vendorId = $this->vendorId($invoice);
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/'.$vendorId => Http::response([
                'id' => 44,
                'invoice_number' => 'MOD-44',
                'type' => 'modification',
                'cancelled' => false,
            ], 200),
        ]);

        $result = $this->app->make(BillingoInvoiceProvider::class)->reconcile(
            $invoice,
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
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('unsupported_invoice_data', $rejection->reason);
            $this->assertSame(['issuance_disabled'], $rejection->details);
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

    public function test_a_missing_online_szamla_record_is_reported_as_an_unknown_status_instead_of_an_exception(): void
    {
        Http::fake(['https://api.billingo.hu/v3/documents/42/online-szamla' => Http::response(['error' => ['message' => 'NavOnlineSzamla is not found.']], 404)]);

        $this->assertSame(['status' => 'unknown'], $this->app->make(BillingoInvoiceProvider::class)->onlineSzamlaStatus('42', $this->credentials()));
    }

    public function test_other_online_szamla_failures_still_surface(): void
    {
        Http::fake(['https://api.billingo.hu/v3/documents/42/online-szamla' => Http::response([], 500)]);

        $this->expectException(BillingoApiException::class);

        $this->app->make(BillingoInvoiceProvider::class)->onlineSzamlaStatus('42', $this->credentials());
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

    /** @return array<string, array{array<string, mixed>, ?string}> */
    public static function providerCurrencies(): array
    {
        return [
            'matching currency' => [['currency' => 'HUF'], null],
            'lower case currency' => [['currency' => 'huf'], null],
            'no currency in the answer' => [[], null],
            'foreign currency' => [['currency' => 'EUR'], 'currency_mismatch'],
            'currency of the wrong type' => [['currency' => 36], 'currency_mismatch'],
            'a document total that differs' => [['gross_total' => 1.0], 'provider_totals_mismatch'],
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    #[DataProvider('providerCurrencies')]
    public function test_reconciliation_accepts_the_document_only_when_the_currency_and_totals_agree(array $extra, ?string $messageCode): void
    {
        $invoice = $this->mappedInvoice();
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/'.$this->vendorId($invoice) => Http::response(BillingoResponses::matching($invoice, [
                'id' => 42,
                'invoice_number' => 'FT-2026-42',
                'type' => 'invoice',
                'cancelled' => false,
                'invoice_date' => CarbonImmutable::today('Europe/Budapest')->toDateString(),
            ], $extra), 200),
        ]);

        $result = $this->app->make(BillingoInvoiceProvider::class)->reconcile($invoice, $this->credentials(), 'operation-key-12345678');

        $this->assertSame($messageCode === null ? InvoiceStatus::Issued : InvoiceStatus::Uncertain, $result->status);
        $this->assertSame($messageCode, $result->messageCode);
        $this->assertSame($messageCode === null ? 'FT-2026-42' : null, $result->invoiceNumber);
        $this->assertSame('42', $result->providerInvoiceId);
    }

    /** @return array<string, array{array<string, mixed>, string|null}> */
    public static function providerPartners(): array
    {
        return [
            'the mapped partner' => [['partner' => ['id' => 303, 'name' => 'Test Buyer']], null],
            'no partner in the answer' => [[], null],
            'a partner without an identifier' => [['partner' => ['name' => 'Test Buyer']], null],
            'another partner' => [['partner' => ['id' => 404, 'name' => 'Somebody Else']], 'partner_mismatch'],
            'a partner identifier of the wrong type' => [['partner' => ['id' => '303']], 'partner_mismatch'],
        ];
    }

    /** @param array<string, mixed> $extra */
    #[DataProvider('providerPartners')]
    public function test_reconciliation_accepts_the_document_only_when_the_partner_agrees(array $extra, ?string $messageCode): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $invoice = $this->issueableInvoice($tenantId, invoiceDate: CarbonImmutable::today('Europe/Budapest'));
        $this->app->make(BillingoTenantMappingDirectory::class)->mapBuyer($invoice, '303');
        $this->app->make(BillingoTenantMappingDirectory::class)->mapVatRate('HU_STANDARD', 2700, '27%');
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/'.$this->vendorId($invoice) => Http::response(BillingoResponses::matching($invoice, [
                'id' => 42,
                'invoice_number' => 'FT-2026-42',
                'type' => 'invoice',
                'cancelled' => false,
                'invoice_date' => CarbonImmutable::today('Europe/Budapest')->toDateString(),
            ], $extra), 200),
        ]);

        $result = $this->app->make(BillingoInvoiceProvider::class)->reconcile($invoice, $this->credentials(), 'operation-key-12345678');

        $this->assertSame($messageCode === null ? InvoiceStatus::Issued : InvoiceStatus::Uncertain, $result->status);
        $this->assertSame($messageCode, $result->messageCode);
        $this->assertSame($messageCode === null ? 'FT-2026-42' : null, $result->invoiceNumber);
    }

    public function test_reconciliation_does_not_adopt_a_document_with_a_partner_when_the_buyer_has_no_mapping(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $invoice = $this->issueableInvoice($tenantId, invoiceDate: CarbonImmutable::today('Europe/Budapest'));
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/'.$this->vendorId($invoice) => Http::response([
                'id' => 42,
                'invoice_number' => 'FT-2026-42',
                'type' => 'invoice',
                'cancelled' => false,
                'invoice_date' => CarbonImmutable::today('Europe/Budapest')->toDateString(),
                'partner' => ['id' => 303],
            ], 200),
        ]);

        $result = $this->app->make(BillingoInvoiceProvider::class)->reconcile($invoice, $this->credentials(), 'operation-key-12345678');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('partner_mismatch', $result->messageCode);
    }

    private function credentials(): InvoiceProviderCredentials
    {
        return new InvoiceProviderCredentials('billingo', ['api_key' => 'test-api-key']);
    }

    private function invoice(int $id = 1): InvoiceData
    {
        return new InvoiceData(
            id: $id,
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
            invoiceDate: CarbonImmutable::today('Europe/Budapest'),
        );
    }

    private function mappedInvoice(): InvoiceData
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->app->make(BillingoTenantMappingDirectory::class)->mapVatRate('HU_STANDARD', 2700, '27%');

        return $this->issueableInvoice($tenantId, invoiceDate: CarbonImmutable::today('Europe/Budapest'));
    }

    private function issueableInvoice(
        int $tenantId,
        InvoiceStatus $status = InvoiceStatus::Uncertain,
        ?CarbonImmutable $invoiceDate = null,
    ): InvoiceData {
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
            invoiceDate: $invoiceDate ?? CarbonImmutable::parse('2026-12-01'),
            buyerStreet: 'Test utca',
            buyerHouseNumber: '1',
            providerCode: 'billingo',
        );
    }

    private function vendorId(InvoiceData $invoice): string
    {
        return $this->app->make(BillingoTenantMappingDirectory::class)->vendorIdForInvoice($invoice);
    }
}

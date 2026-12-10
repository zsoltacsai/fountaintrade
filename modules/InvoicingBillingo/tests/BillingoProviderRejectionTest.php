<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingBillingo\Client\BillingoApiException;
use FountainTrade\InvoicingBillingo\Providers\BillingoInvoiceProvider;
use FountainTrade\InvoicingBillingo\Services\BillingoSellerProfileVerifier;
use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BillingoProviderRejectionTest extends TestCase
{
    use Concerns\InteractsWithBillingoTenants;
    use RefreshDatabase;

    private const OPERATION_KEY = 'operation-key-rejection-12345';

    private int $documentStatus = 200;

    private string $profileName = 'Invoice Store Ltd.';

    private bool $connectionFailure = false;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['invoicing-billingo.issuance_enabled' => true]);
    }

    /** @return array<string, array{int}> */
    public static function definitiveStatuses(): array
    {
        return ['bad request' => [400], 'unauthorized' => [401], 'forbidden' => [403], 'unprocessable' => [422]];
    }

    /** @return array<string, array{int}> */
    public static function undecidedStatuses(): array
    {
        return ['timeout' => [408], 'conflict' => [409], 'rate limited' => [429], 'server error' => [500], 'gateway' => [503]];
    }

    #[DataProvider('definitiveStatuses')]
    public function test_a_client_error_response_to_document_creation_is_a_definitive_rejection(int $status): void
    {
        $invoice = $this->verifiedInvoice($status);

        try {
            $this->app->make(BillingoInvoiceProvider::class)->issue($invoice, $this->credentials(), self::OPERATION_KEY);
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('provider_http_error', $rejection->reason);
            $this->assertSame($status, $rejection->httpStatus);
            $this->assertStringNotContainsString('test-api-key', $rejection->getMessage());
        }

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST' && str_ends_with($request->url(), '/documents'));
    }

    #[DataProvider('undecidedStatuses')]
    public function test_retryable_or_server_side_responses_keep_the_outcome_undecided(int $status): void
    {
        $invoice = $this->verifiedInvoice($status);

        try {
            $this->app->make(BillingoInvoiceProvider::class)->issue($invoice, $this->credentials(), self::OPERATION_KEY);
            $this->fail('Expected the original API exception.');
        } catch (BillingoApiException $exception) {
            $this->assertSame($status, $exception->httpStatus);
        }
    }

    public function test_a_connection_failure_keeps_the_outcome_undecided(): void
    {
        $invoice = $this->verifiedInvoice(200);
        $this->connectionFailure = true;

        $this->expectException(BillingoApiException::class);

        $this->app->make(BillingoInvoiceProvider::class)->issue($invoice, $this->credentials(), self::OPERATION_KEY);
    }

    public function test_a_seller_profile_that_no_longer_matches_is_a_rejection_before_any_document_is_sent(): void
    {
        $invoice = $this->verifiedInvoice(200);
        $this->profileName = 'Somebody Else Ltd.';

        try {
            $this->app->make(BillingoInvoiceProvider::class)->issue($invoice, $this->credentials(), self::OPERATION_KEY);
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('unsupported_invoice_data', $rejection->reason);
            $this->assertSame(['seller_profile_not_verified'], $rejection->details);
        }

        Http::assertNotSent(fn (ClientRequest $request): bool => $request->method() === 'POST');
    }

    private function credentials(): InvoiceProviderCredentials
    {
        return new InvoiceProviderCredentials('billingo', ['api_key' => 'test-api-key']);
    }

    private function verifiedInvoice(int $documentStatus): InvoiceData
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $invoice = $this->invoice($tenantId);
        $mappings = $this->app->make(BillingoTenantMappingDirectory::class);
        $mappings->saveSettings('101', '202');
        $mappings->mapBuyer($invoice, '303');
        $mappings->mapVatRate('HU_STANDARD', 2700, '27%');

        $this->fakeBillingo();
        $fingerprint = $this->app->make(BillingoSellerProfileVerifier::class)->verify($invoice->seller, $this->credentials(), '101', '202');
        $mappings->markSellerVerified($fingerprint);

        $this->documentStatus = $documentStatus;

        return $invoice;
    }

    private function fakeBillingo(): void
    {
        Http::fake([
            'https://api.billingo.hu/v3/document-blocks*' => Http::response(['data' => [['id' => 101, 'name' => 'Block', 'prefix' => 'FT']], 'last_page' => 1]),
            'https://api.billingo.hu/v3/bank-accounts/202' => Http::response(['account_number' => '11111111-22222222-33333333']),
            'https://api.billingo.hu/v3/bank-accounts*' => Http::response(['data' => [['id' => 202, 'name' => 'Main', 'currency' => 'HUF', 'account_number' => '11111111-22222222-33333333']], 'last_page' => 1]),
            'https://api.billingo.hu/v3/organization-settings/profile' => fn () => Http::response([
                'name' => $this->profileName,
                'tax_code' => '12345678-2-42',
                'address' => ['country_code' => 'HU', 'post_code' => '6720', 'city' => 'Szeged', 'address' => 'Test utca 1'],
            ]),
            'https://api.billingo.hu/v3/documents' => fn () => $this->connectionFailure
                ? throw new ConnectionException('timeout')
                : Http::response(['message' => 'rejected', 'api_key' => 'test-api-key'], $this->documentStatus),
        ]);
    }

    private function invoice(int $tenantId): InvoiceData
    {
        return new InvoiceData(
            id: 1,
            tenantId: $tenantId,
            status: InvoiceStatus::Uncertain,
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
            note: null,
            actorId: 1,
            createdAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            updatedAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            lines: [new InvoiceLineData(1, 'Test line', '1', 1000, 2700, 1000, 270, 1270, 'db', 'HU_STANDARD', VatTreatment::Standard)],
            type: InvoiceType::Normal,
            seller: new InvoiceSellerSnapshot('Invoice Store Ltd.', null, 'company', '12345678-2-42', null, null, null, null, 'general', 'HU', '6720', 'Szeged', 'Test utca', null, '1', null, null, null, '11111111-22222222-33333333', null, null, 'wire_transfer', 8),
            fulfillmentDate: CarbonImmutable::today('Europe/Budapest'),
            dueDate: CarbonImmutable::today('Europe/Budapest')->addDays(8),
            paymentMethod: 'transfer',
            languageCode: 'hu',
            invoiceDate: CarbonImmutable::today('Europe/Budapest'),
            buyerStreet: 'Test utca',
            buyerHouseNumber: '1',
            providerCode: 'billingo',
        );
    }
}

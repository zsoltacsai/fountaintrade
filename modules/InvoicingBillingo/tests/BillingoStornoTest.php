<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingBillingo\Client\BillingoApiException;
use FountainTrade\InvoicingBillingo\Providers\BillingoInvoiceProvider;
use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BillingoStornoTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://api.billingo.hu/v3/documents';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['invoicing-billingo.issuance_enabled' => true]);
    }

    public function test_storno_is_supported_only_while_issuance_is_open_and_modification_stays_closed(): void
    {
        $provider = $this->provider();

        $this->assertTrue($provider->supportsOperation(InvoiceOperation::Storno));
        $this->assertTrue($provider->supportsOperation(InvoiceOperation::Issue));
        $this->assertFalse($provider->supportsOperation(InvoiceOperation::Modification));

        config(['invoicing-billingo.issuance_enabled' => false]);
        $this->assertFalse($provider->supportsOperation(InvoiceOperation::Storno));
    }

    public function test_storno_preflight_requires_an_issued_billingo_original_with_a_numeric_document_id(): void
    {
        $provider = $this->provider();

        $this->assertTrue($provider->isLocallyReady($this->storno(InvoiceStatus::Draft), InvoiceOperation::Storno, $this->original(), $this->credentials()));
        $this->assertFalse($provider->isLocallyReady($this->storno(InvoiceStatus::Draft), InvoiceOperation::Storno, null, $this->credentials()));
        $this->assertFalse($provider->isLocallyReady($this->storno(InvoiceStatus::Draft), InvoiceOperation::Storno, $this->original(providerId: '../42'), $this->credentials()));
        $this->assertFalse($provider->isLocallyReady($this->storno(InvoiceStatus::Draft), InvoiceOperation::Storno, $this->original(status: InvoiceStatus::Uncertain), $this->credentials()));
        $this->assertFalse($provider->isLocallyReady($this->storno(InvoiceStatus::Draft), InvoiceOperation::Storno, $this->original(providerCode: 'szamlazz'), $this->credentials()));
        $this->assertFalse($provider->isLocallyReady($this->storno(InvoiceStatus::Uncertain), InvoiceOperation::Storno, $this->original(), $this->credentials()));
        $this->assertFalse($provider->isLocallyReady($this->storno(InvoiceStatus::Draft), InvoiceOperation::Storno, $this->original(), new InvoiceProviderCredentials('billingo', [])));
        $this->assertFalse($provider->isLocallyReady($this->storno(InvoiceStatus::Draft), InvoiceOperation::Modification, $this->original(), $this->credentials()));
        Http::assertNothingSent();
    }

    public function test_storno_cancels_the_original_document_and_returns_the_provider_cancellation(): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', false)),
            self::BASE.'/42/cancel' => Http::response($this->document(77, 'cancellation', 'ST-1', true, '2026-12-10')),
        ]);

        $result = $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('77', $result->providerInvoiceId);
        $this->assertSame('ST-1', $result->invoiceNumber);
        $this->assertSame('2026-12-10', $result->invoiceDate?->toDateString());
        Http::assertSent(function (ClientRequest $request): bool {
            return $request->method() === 'POST'
                && $request->url() === self::BASE.'/42/cancel'
                && $request->hasHeader('X-API-KEY', 'test-api-key')
                && array_keys($request->data()) === ['cancellation_reason'];
        });
        Http::assertSentCount(2);
    }

    public function test_an_already_cancelled_original_is_not_cancelled_again(): void
    {
        Http::fake([self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', true))]);

        $result = $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('original_already_cancelled', $result->messageCode);
        Http::assertNotSent(fn (ClientRequest $request): bool => $request->method() === 'POST');
    }

    public function test_a_provider_document_that_does_not_match_the_original_is_rejected_before_any_cancellation(): void
    {
        Http::fake([self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'SOMETHING-ELSE', false))]);

        try {
            $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('original_document_mismatch', $rejection->reason);
        }

        Http::assertNotSent(fn (ClientRequest $request): bool => $request->method() === 'POST');
    }

    /** @return array<string, array{int, bool}> */
    public static function cancellationFailures(): array
    {
        return ['unprocessable' => [422, true], 'unauthorized' => [401, true], 'rate limited' => [429, false], 'server error' => [500, false]];
    }

    #[DataProvider('cancellationFailures')]
    public function test_a_client_error_to_the_cancellation_is_a_rejection_and_other_failures_stay_undecided(int $status, bool $definitive): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', false)),
            self::BASE.'/42/cancel' => Http::response(['message' => 'x'], $status),
        ]);

        try {
            $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
            $this->fail('Expected an exception for status '.$status);
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertTrue($definitive);
            $this->assertSame($status, $rejection->httpStatus);
        } catch (BillingoApiException $exception) {
            $this->assertFalse($definitive);
            $this->assertSame($status, $exception->httpStatus);
        }
    }

    public function test_an_unreadable_cancellation_response_leaves_the_outcome_uncertain(): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', false)),
            self::BASE.'/42/cancel' => Http::response($this->document(77, 'invoice', 'ST-1', true, '2026-12-10')),
        ]);

        $result = $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('provider_document_mismatch', $result->messageCode);
        $this->assertNull($result->invoiceNumber);
    }

    public function test_storno_is_rejected_without_network_while_issuance_is_closed(): void
    {
        config(['invoicing-billingo.issuance_enabled' => false]);
        Http::fake();

        try {
            $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame(['issuance_disabled'], $rejection->details);
        }

        Http::assertNothingSent();
    }

    public function test_derived_reconciliation_adopts_the_single_cancellation_document_of_a_cancelled_original(): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', true) + ['related_documents' => [['id' => 77, 'invoice_number' => 'ST-1']]]),
            self::BASE.'/77' => Http::response($this->document(77, 'cancellation', 'ST-1', true, '2026-12-10')),
        ]);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('77', $result->providerInvoiceId);
        $this->assertSame('ST-1', $result->invoiceNumber);
    }

    public function test_derived_reconciliation_reports_an_uncancelled_original_as_a_rejection(): void
    {
        Http::fake([self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', false))]);

        try {
            $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('original_not_cancelled', $rejection->reason);
        }
    }

    public function test_derived_reconciliation_stays_uncertain_without_exactly_one_cancellation_document(): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', true) + ['related_documents' => [['id' => 77], ['id' => 78]]]),
            self::BASE.'/77' => Http::response($this->document(77, 'cancellation', 'ST-1', true, '2026-12-10')),
            self::BASE.'/78' => Http::response($this->document(78, 'cancellation', 'ST-2', true, '2026-12-10')),
        ]);

        $ambiguous = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
        $this->assertSame('cancellation_document_ambiguous', $ambiguous->messageCode);

    }

    public function test_derived_reconciliation_stays_uncertain_when_no_cancellation_document_is_linked(): void
    {
        Http::fake([self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', true))]);
        $missing = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
        $this->assertSame('cancellation_document_not_found', $missing->messageCode);
    }

    public function test_the_vendor_reference_reconciliation_does_not_run_for_derived_documents(): void
    {
        Http::fake();

        $result = $this->provider()->reconcile($this->storno(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame('derived_reconciliation_required', $result->messageCode);
        Http::assertNothingSent();
    }

    public function test_related_documents_given_as_bare_integers_are_ignored_and_never_fetched(): void
    {
        Http::fake([self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', true) + ['related_documents' => [77, '78', null, true]])]);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame('cancellation_document_not_found', $result->messageCode);
        Http::assertSentCount(1);
    }

    public function test_related_documents_with_unusable_identifiers_are_skipped(): void
    {
        Http::fake([self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', true) + ['related_documents' => [['id' => '77'], ['id' => 0], ['id' => 42], ['id' => -3], ['invoice_number' => 'ST-1']]])]);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame('cancellation_document_not_found', $result->messageCode);
        Http::assertSentCount(1);
    }

    public function test_a_related_document_that_is_not_a_cancellation_is_not_adopted(): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', true) + ['related_documents' => [['id' => 77]]]),
            self::BASE.'/77' => Http::response($this->document(77, 'modification', 'MOD-1', false, '2026-12-10')),
        ]);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('cancellation_document_not_found', $result->messageCode);
    }

    public function test_a_related_document_whose_identifier_differs_from_the_link_is_not_adopted(): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', true) + ['related_documents' => [['id' => 77]]]),
            self::BASE.'/77' => Http::response($this->document(99, 'cancellation', 'ST-9', true, '2026-12-10')),
        ]);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame('cancellation_document_not_found', $result->messageCode);
    }

    public function test_a_derived_document_that_is_not_a_storno_is_not_reconciled_through_the_original(): void
    {
        Http::fake();
        $modification = $this->data(2, InvoiceStatus::Uncertain, InvoiceType::Modification, 1, 'billingo', null, null);

        $result = $this->provider()->reconcileDerived($modification, $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('derived_reconciliation_unsupported', $result->messageCode);
        Http::assertNothingSent();
    }

    public function test_a_storno_whose_original_has_no_provider_document_is_not_reconciled(): void
    {
        Http::fake();
        $unlinked = $this->data(1, InvoiceStatus::Issued, InvoiceType::Normal, null, 'billingo', null, 'FT-1');

        $result = $this->provider()->reconcileDerived($this->storno(), $unlinked, $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame('derived_reconciliation_unsupported', $result->messageCode);
        Http::assertNothingSent();
    }

    /** @return array<string, array{int}> */
    public static function derivedLookupFailures(): array
    {
        return ['server error' => [500], 'rate limited' => [429], 'not found' => [404], 'unauthorized' => [401]];
    }

    #[DataProvider('derivedLookupFailures')]
    public function test_a_failing_lookup_of_the_original_document_is_surfaced_without_a_verdict(int $status): void
    {
        Http::fake([self::BASE.'/42' => Http::response(['message' => 'x'], $status)]);

        try {
            $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
            $this->fail('Expected the provider failure to surface.');
        } catch (BillingoApiException $exception) {
            $this->assertSame($status, $exception->httpStatus);
        }
    }

    #[DataProvider('derivedLookupFailures')]
    public function test_a_failing_lookup_of_the_related_document_is_surfaced_without_a_verdict(int $status): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response($this->document(42, 'invoice', 'FT-1', true) + ['related_documents' => [['id' => 77]]]),
            self::BASE.'/77' => Http::response(['message' => 'x'], $status),
        ]);

        try {
            $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
            $this->fail('Expected the provider failure to surface.');
        } catch (BillingoApiException $exception) {
            $this->assertSame($status, $exception->httpStatus);
        }
    }

    public function test_storno_of_a_modification_document_cancels_the_provider_modification(): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response($this->document(42, 'modification', 'MOD-1', false)),
            self::BASE.'/42/cancel' => Http::response($this->document(77, 'cancellation', 'ST-1', true, '2026-12-10')),
        ]);
        $modification = $this->data(1, InvoiceStatus::Issued, InvoiceType::Modification, 5, 'billingo', '42', 'MOD-1');

        $result = $this->provider()->requestStorno($this->storno(), $modification, $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('ST-1', $result->invoiceNumber);
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST' && $request->url() === self::BASE.'/42/cancel');
    }

    /** @return array<string, array{string}> */
    public static function documentTypesThatCannotBeCancelled(): array
    {
        return ['cancellation' => ['cancellation'], 'proforma' => ['proforma'], 'draft' => ['draft'], 'advance' => ['advance']];
    }

    #[DataProvider('documentTypesThatCannotBeCancelled')]
    public function test_a_provider_document_of_another_type_is_never_cancelled(string $type): void
    {
        Http::fake([self::BASE.'/42' => Http::response($this->document(42, $type, 'FT-1', false))]);

        try {
            $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('original_document_mismatch', $rejection->reason);
        }

        Http::assertNotSent(fn (ClientRequest $request): bool => $request->method() === 'POST');
    }

    public function test_a_provider_document_with_another_identifier_than_the_original_is_never_cancelled(): void
    {
        Http::fake([self::BASE.'/42' => Http::response($this->document(43, 'invoice', 'FT-1', false))]);

        try {
            $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('original_document_mismatch', $rejection->reason);
        }

        Http::assertNotSent(fn (ClientRequest $request): bool => $request->method() === 'POST');
    }

    public function test_the_vendor_reference_is_tenant_scoped_so_another_tenants_invoice_never_reads_the_document(): void
    {
        $tenantA = $this->invoiceOfTenant(10, 7);
        $tenantB = $this->invoiceOfTenant(11, 7);
        $directory = $this->app->make(BillingoTenantMappingDirectory::class);
        $vendorA = $directory->vendorIdForInvoice($tenantA);
        $this->assertNotSame($vendorA, $directory->vendorIdForInvoice($tenantB));
        Http::fake([
            'https://api.billingo.hu/v3/documents/vendor/'.$vendorA => Http::response($this->document(42, 'invoice', 'FT-1', false, CarbonImmutable::today('Europe/Budapest')->toDateString())),
            'https://api.billingo.hu/v3/documents/vendor/*' => Http::response([], 404),
        ]);

        $own = $this->provider()->reconcile($tenantA, $this->credentials(), 'operation-key-12345678');
        $this->assertSame(InvoiceStatus::Issued, $own->status);

        try {
            $this->provider()->reconcile($tenantB, $this->credentials(), 'operation-key-12345678');
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('document_not_found', $rejection->reason);
        }
    }

    private function invoiceOfTenant(int $tenantId, int $invoiceId): InvoiceData
    {
        return new InvoiceData(
            id: $invoiceId,
            tenantId: $tenantId,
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
            lines: [],
            type: InvoiceType::Normal,
            invoiceDate: CarbonImmutable::today('Europe/Budapest'),
        );
    }

    private function provider(): BillingoInvoiceProvider
    {
        return $this->app->make(BillingoInvoiceProvider::class);
    }

    private function credentials(): InvoiceProviderCredentials
    {
        return new InvoiceProviderCredentials('billingo', ['api_key' => 'test-api-key']);
    }

    /** @return array<string, mixed> */
    private function document(int $id, string $type, string $number, bool $cancelled, string $date = '2026-12-01'): array
    {
        return ['id' => $id, 'type' => $type, 'invoice_number' => $number, 'cancelled' => $cancelled, 'invoice_date' => $date];
    }

    private function original(string $providerId = '42', InvoiceStatus $status = InvoiceStatus::Issued, string $providerCode = 'billingo'): InvoiceData
    {
        return $this->data(1, $status, InvoiceType::Normal, null, $providerCode, $providerId, 'FT-1');
    }

    private function storno(InvoiceStatus $status = InvoiceStatus::Uncertain): InvoiceData
    {
        return $this->data(2, $status, InvoiceType::Storno, 1, 'billingo', null, null);
    }

    private function data(int $id, InvoiceStatus $status, InvoiceType $type, ?int $originalId, string $providerCode, ?string $providerId, ?string $number): InvoiceData
    {
        return new InvoiceData(
            id: $id,
            tenantId: 10,
            status: $status,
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
            invoiceNumber: $number,
            type: $type,
            originalInvoiceId: $originalId,
            providerCode: $providerCode,
            providerInvoiceId: $providerId,
        );
    }
}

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
use FountainTrade\InvoicingBillingo\Tests\Fixtures\BillingoResponses;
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
        $this->enableFeature('invoicing-billingo.provider');
        config(['invoicing-billingo.installation_id' => 'test-installation']);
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

    public function test_a_repeated_cancellation_race_leaves_the_storno_uncertain_for_reconciliation(): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response(BillingoResponses::invoice(42, 'FT-1', false, '2026-12-01')),
            self::BASE.'/42/cancel' => Http::response(BillingoResponses::error('Cannot cancel the document (id:42).'), 400),
        ]);

        $result = $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('cancellation_state_unknown', $result->messageCode);
        $this->assertNull($result->providerInvoiceId);
    }

    public function test_the_storno_that_lost_the_race_is_then_adopted_by_the_derived_reconciliation(): void
    {
        Http::fake([
            self::BASE.'/42' => Http::sequence()
                ->push(BillingoResponses::invoice(42, 'FT-1', false, '2026-12-01'))
                ->push(BillingoResponses::invoice(42, 'FT-1', true, '2026-12-01')),
            self::BASE.'/42/cancel' => Http::response(BillingoResponses::error('Cannot cancel the document (id:42).'), 400),
            self::BASE.'?*' => Http::response(BillingoResponses::page([BillingoResponses::cancellation(77, 'ST-1', 42, 'FT-1', '2026-12-10')])),
        ]);

        $first = $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
        $second = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame('cancellation_state_unknown', $first->messageCode);
        $this->assertSame(InvoiceStatus::Issued, $second->status);
        $this->assertSame('ST-1', $second->invoiceNumber);
    }

    public function test_another_bad_request_answer_to_the_cancellation_is_still_a_definitive_rejection(): void
    {
        Http::fake([
            self::BASE.'/42' => Http::response(BillingoResponses::invoice(42, 'FT-1', false, '2026-12-01')),
            self::BASE.'/42/cancel' => Http::response(BillingoResponses::error('Something else is wrong.'), 400),
        ]);

        try {
            $this->provider()->requestStorno($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame(400, $rejection->httpStatus);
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

    public function test_derived_reconciliation_adopts_the_cancellation_listed_for_the_original(): void
    {
        $this->fakeOriginal(true);
        $this->fakeList([BillingoResponses::invoice(41, 'FT-0'), BillingoResponses::cancellation(77, 'ST-1', 42, 'FT-1', '2026-12-10')]);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('77', $result->providerInvoiceId);
        $this->assertSame('ST-1', $result->invoiceNumber);
        $this->assertSame('2026-12-10', $result->invoiceDate?->toDateString());
        Http::assertSent(function (ClientRequest $request): bool {
            if (! str_contains($request->url(), '/documents?')) {
                return false;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $query['type'] === 'cancellation'
                && $query['start_date'] === '2026-12-01'
                && $query['end_date'] === CarbonImmutable::today('Europe/Budapest')->addDay()->toDateString()
                && $query['per_page'] === '100'
                && $query['page'] === '1';
        });
    }

    public function test_the_measured_direction_is_used_the_original_does_not_list_its_cancellation(): void
    {
        $this->fakeOriginal(true);
        $this->fakeList([BillingoResponses::cancellation(77, 'ST-1', 42, 'FT-1')]);
        $this->assertSame([], BillingoResponses::invoice(42, 'FT-1', true)['related_documents']);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        Http::assertSentCount(2);
    }

    public function test_derived_reconciliation_reports_an_uncancelled_original_as_a_rejection(): void
    {
        $this->fakeOriginal(false);

        try {
            $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('original_not_cancelled', $rejection->reason);
        }

        Http::assertSentCount(1);
    }

    public function test_derived_reconciliation_stays_uncertain_when_two_cancellations_point_at_the_original(): void
    {
        $this->fakeOriginal(true);
        $this->fakeList([BillingoResponses::cancellation(77, 'ST-1', 42, 'FT-1'), BillingoResponses::cancellation(78, 'ST-2', 42, 'FT-1')]);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('cancellation_document_ambiguous', $result->messageCode);
    }

    /** @return array<string, array{array<array-key, mixed>}> */
    public static function listsWithoutACancellationOfTheOriginal(): array
    {
        $unrelated = BillingoResponses::cancellation(77, 'ST-1', 43, 'FT-9');

        return [
            'empty list' => [[]],
            'cancellation of another document' => [[$unrelated]],
            'cancellation with bare integer references' => [[['related_documents' => [42]] + $unrelated]],
            'cancellation with a string identifier' => [[['related_documents' => [['id' => '42']]] + $unrelated]],
            'cancellation without references' => [[['related_documents' => []] + $unrelated]],
            'invoice that references the original' => [[['type' => 'invoice'] + BillingoResponses::cancellation(77, 'ST-1', 42, 'FT-1')]],
            'the original itself' => [[['related_documents' => [['id' => 42]]] + ['type' => 'cancellation'] + BillingoResponses::invoice(42, 'FT-1', true)]],
            'a non-array item' => [['ST-1']],
            'a reference that carries another invoice number' => [[BillingoResponses::cancellation(77, 'ST-1', 42, 'FT-OTHER')]],
            'a reference whose invoice number is not a string' => [[['related_documents' => [['id' => 42, 'invoice_number' => 1]]] + $unrelated]],
        ];
    }

    /** @param array<array-key, mixed> $items */
    #[DataProvider('listsWithoutACancellationOfTheOriginal')]
    public function test_derived_reconciliation_stays_uncertain_without_a_valid_cancellation_of_the_original(array $items): void
    {
        $this->fakeOriginal(true);
        $this->fakeList($items);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('cancellation_document_not_found', $result->messageCode);
    }

    public function test_a_reference_without_an_invoice_number_still_identifies_the_original_by_its_id(): void
    {
        $this->fakeOriginal(true);
        $this->fakeList([['related_documents' => [['id' => 42]]] + BillingoResponses::cancellation(77, 'ST-1', 42, 'FT-1')]);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('ST-1', $result->invoiceNumber);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function listingsWithoutAKnownPageCount(): array
    {
        return [
            'no last page' => [['last_page' => null]],
            'a last page of the wrong type' => [['last_page' => '1']],
            'a last page below one' => [['last_page' => 0]],
        ];
    }

    /** @param array<string, mixed> $override */
    #[DataProvider('listingsWithoutAKnownPageCount')]
    public function test_a_listing_without_a_known_page_count_is_not_taken_as_complete(array $override): void
    {
        $this->fakeOriginal(true);
        Http::fake(fn (ClientRequest $request) => str_contains($request->url(), 'type=cancellation')
            ? Http::response($override + BillingoResponses::page([BillingoResponses::cancellation(77, 'ST-1', 42, 'FT-1')]))
            : Http::response(BillingoResponses::invoice(42, 'FT-1', true, '2026-12-01')));

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('cancellation_lookup_incomplete', $result->messageCode);
    }

    public function test_derived_reconciliation_follows_the_pages_of_the_listing(): void
    {
        $pages = [
            1 => BillingoResponses::page([BillingoResponses::cancellation(70, 'ST-0', 43, 'FT-9')], 1, 2),
            2 => BillingoResponses::page([BillingoResponses::cancellation(77, 'ST-1', 42, 'FT-1')], 2, 2),
        ];
        $requested = [];
        Http::fake(function (ClientRequest $request) use ($pages, &$requested) {
            if (! str_contains($request->url(), 'type=cancellation')) {
                return Http::response(BillingoResponses::invoice(42, 'FT-1', true, '2026-12-01'));
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $requested[] = (int) $query['page'];

            return Http::response($pages[(int) $query['page']]);
        });

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('77', $result->providerInvoiceId);
        $this->assertSame([1, 2], $requested);
    }

    public function test_derived_reconciliation_gives_up_at_the_page_limit_instead_of_guessing(): void
    {
        $requested = 0;
        Http::fake(function (ClientRequest $request) use (&$requested) {
            if (! str_contains($request->url(), 'type=cancellation')) {
                return Http::response(BillingoResponses::invoice(42, 'FT-1', true, '2026-12-01'));
            }

            $requested++;

            return Http::response(BillingoResponses::page([BillingoResponses::cancellation(70, 'ST-0', 43, 'FT-9')], 1, 50));
        });

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('cancellation_lookup_incomplete', $result->messageCode);
        $this->assertSame(5, $requested);
    }

    public function test_derived_reconciliation_does_not_adopt_a_match_it_cannot_prove_unique(): void
    {
        Http::fake(fn (ClientRequest $request) => str_contains($request->url(), 'type=cancellation')
            ? Http::response(BillingoResponses::page([BillingoResponses::cancellation(77, 'ST-1', 42, 'FT-1')], 1, 50))
            : Http::response(BillingoResponses::invoice(42, 'FT-1', true, '2026-12-01')));

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame('cancellation_lookup_incomplete', $result->messageCode);
    }

    /** @return array<string, array{mixed}> */
    public static function unreadableListings(): array
    {
        return ['no data key' => [['total' => 0]], 'data is not a list' => [['data' => 'x']], 'not json' => ['plain text']];
    }

    #[DataProvider('unreadableListings')]
    public function test_an_unreadable_listing_leaves_the_outcome_uncertain(mixed $body): void
    {
        Http::fake(fn (ClientRequest $request) => ! str_contains($request->url(), 'type=cancellation')
            ? Http::response(BillingoResponses::invoice(42, 'FT-1', true, '2026-12-01'))
            : (is_array($body) ? Http::response($body) : Http::response((string) $body, 200)));

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('invalid_provider_response', $result->messageCode);
    }

    public function test_an_original_without_a_readable_invoice_date_cannot_anchor_the_listing(): void
    {
        Http::fake([self::BASE.'/42' => Http::response(['invoice_date' => 'yesterday'] + BillingoResponses::invoice(42, 'FT-1', true))]);

        $result = $this->provider()->reconcileDerived($this->storno(), $this->original(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame('invalid_invoice_date', $result->messageCode);
        Http::assertSentCount(1);
    }

    public function test_the_vendor_reference_reconciliation_does_not_run_for_derived_documents(): void
    {
        Http::fake();

        $result = $this->provider()->reconcile($this->storno(), $this->credentials(), 'operation-key-storno-1234');

        $this->assertSame('derived_reconciliation_required', $result->messageCode);
        Http::assertNothingSent();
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
    public function test_a_failing_listing_is_surfaced_without_a_verdict(int $status): void
    {
        Http::fake(fn (ClientRequest $request) => str_contains($request->url(), 'type=cancellation')
            ? Http::response(BillingoResponses::error('x'), $status)
            : Http::response(BillingoResponses::invoice(42, 'FT-1', true, '2026-12-01')));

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
            'https://api.billingo.hu/v3/documents/vendor/'.$vendorA => Http::response(BillingoResponses::matching($tenantA, array_diff_key($this->document(42, 'invoice', 'FT-1', false, CarbonImmutable::today('Europe/Budapest')->toDateString()), ['partner' => true]))),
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
        $document = $type === 'cancellation'
            ? BillingoResponses::cancellation($id, $number, 42, 'FT-1', $date)
            : BillingoResponses::invoice($id, $number, $cancelled, $date);

        return ['type' => $type] + $document;
    }

    private function fakeOriginal(bool $cancelled): void
    {
        Http::fake([self::BASE.'/42' => Http::response(BillingoResponses::invoice(42, 'FT-1', $cancelled, '2026-12-01'))]);
    }

    /** @param array<array-key, mixed> $items */
    private function fakeList(array $items): void
    {
        Http::fake([self::BASE.'?*' => Http::response(BillingoResponses::page($items))]);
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

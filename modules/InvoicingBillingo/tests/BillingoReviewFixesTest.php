<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingBillingo\Providers\BillingoInvoiceProvider;
use FountainTrade\InvoicingBillingo\Services\BillingoSellerProfileVerifier;
use FountainTrade\InvoicingBillingo\Services\BillingoTenantMappingDirectory;
use FountainTrade\InvoicingBillingo\Tests\Concerns\InteractsWithBillingoTenants;
use FountainTrade\InvoicingBillingo\Tests\Fixtures\BillingoResponses;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BillingoReviewFixesTest extends TestCase
{
    use InteractsWithBillingoTenants;
    use RefreshDatabase;

    private const OPERATION_KEY = 'operation-key-review-12345678';

    /** @var array<string, mixed> */
    private array $created = [];

    /** @var array<string, array<string, mixed>> */
    private array $vendorDocuments = [];

    /** @var array<string, mixed> */
    private array $partner = ['id' => 303, 'name' => 'Test Buyer', 'taxcode' => '12345678-1-42'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableFeature('invoicing-billingo.provider');
        config(['invoicing-billingo.installation_id' => 'test-installation', 'invoicing-billingo.issuance_enabled' => true]);
        $this->created = [];
        $this->vendorDocuments = [];
        $this->partner = ['id' => 303, 'name' => 'Test Buyer', 'taxcode' => '12345678-1-42'];
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function divergingDocuments(): array
    {
        return [
            'a different gross total in the summary' => [['summary' => ['gross_amount_local' => 1300.0]], 'provider_totals_mismatch'],
            'a different document total' => [['gross_total' => 1300], 'provider_totals_mismatch'],
            'no items in the document' => [['items' => null], 'provider_document_unverifiable'],
            'another item name' => [['items' => [['name' => 'Something else', 'quantity' => 1, 'net_unit_amount' => 1000, 'vat' => '27%']]], 'provider_items_mismatch'],
            'another item quantity' => [['items' => [['name' => 'Test line', 'quantity' => 2, 'net_unit_amount' => 1000, 'vat' => '27%']]], 'provider_items_mismatch'],
            'another item unit price' => [['items' => [['name' => 'Test line', 'quantity' => 1, 'net_unit_amount' => 900, 'vat' => '27%']]], 'provider_items_mismatch'],
            'another item vat code' => [['items' => [['name' => 'Test line', 'quantity' => 1, 'net_unit_amount' => 1000, 'vat' => '5%']]], 'provider_items_mismatch'],
            'another item net amount with equal totals' => [['items' => [self::itemWith(['net_amount' => 1001])]], 'provider_items_mismatch'],
            'another item vat amount with equal totals' => [['items' => [self::itemWith(['vat_amount' => 269])]], 'provider_items_mismatch'],
            'another item gross amount with equal totals' => [['items' => [self::itemWith(['gross_amount' => 1271])]], 'provider_items_mismatch'],
            'an item without amounts' => [['items' => [self::itemWith(['net_amount' => null, 'vat_amount' => null, 'gross_amount' => null])]], 'provider_document_unverifiable'],
            'an additional item' => [['items' => [
                ['name' => 'Test line', 'quantity' => 1, 'net_unit_amount' => 1000, 'vat' => '27%'],
                ['name' => 'Extra', 'quantity' => 1, 'net_unit_amount' => 1, 'vat' => '27%'],
            ]], 'provider_items_mismatch'],
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function itemWith(array $changes): array
    {
        return array_filter(
            [...['name' => 'Test line', 'quantity' => 1, 'net_unit_amount' => 1000, 'vat' => '27%', 'net_amount' => 1000, 'vat_amount' => 270, 'gross_amount' => 1270], ...$changes],
            static fn (mixed $value): bool => $value !== null,
        );
    }

    /** @param array<string, mixed> $override */
    #[DataProvider('divergingDocuments')]
    public function test_a_created_document_that_differs_from_the_local_invoice_is_left_uncertain(array $override, string $messageCode): void
    {
        $invoice = $this->preparedInvoice();
        $this->created = $this->diverge(BillingoResponses::matching($invoice, $this->baseDocument()), $override);

        $result = $this->provider()->issue($invoice, $this->credentials(), self::OPERATION_KEY);

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame($messageCode, $result->messageCode);
        $this->assertSame('4242', $result->providerInvoiceId);
        $this->assertNull($result->invoiceNumber);
    }

    /** @param array<string, mixed> $override */
    #[DataProvider('divergingDocuments')]
    public function test_a_reconciled_document_that_differs_from_the_local_invoice_is_left_uncertain(array $override, string $messageCode): void
    {
        $invoice = $this->preparedInvoice();
        $document = $this->diverge(BillingoResponses::matching($invoice, $this->baseDocument()), $override);
        $this->vendorDocuments[$this->app->make(BillingoTenantMappingDirectory::class)->vendorIdForInvoice($invoice)] = $document;

        $result = $this->provider()->reconcile($invoice, $this->credentials(), self::OPERATION_KEY);

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame($messageCode, $result->messageCode);
    }

    public function test_a_created_document_that_matches_the_local_invoice_is_issued(): void
    {
        $invoice = $this->preparedInvoice();
        $this->created = BillingoResponses::matching($invoice, $this->baseDocument());

        $result = $this->provider()->issue($invoice, $this->credentials(), self::OPERATION_KEY);

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('FT-2026-4242', $result->invoiceNumber);
    }

    public function test_item_amounts_that_differ_only_by_the_per_rate_rounding_do_not_block_the_issue(): void
    {
        $invoice = $this->preparedInvoice();
        $this->created = [...BillingoResponses::matching($invoice, $this->baseDocument()), 'items' => [self::itemWith(['net_amount' => 1000.4, 'vat_amount' => 270.45, 'gross_amount' => 1270.85])]];

        $result = $this->provider()->issue($invoice, $this->credentials(), self::OPERATION_KEY);

        $this->assertSame(InvoiceStatus::Issued, $result->status);
    }

    public function test_the_vat_allocation_of_equal_items_under_one_rate_is_accepted(): void
    {
        $invoice = $this->preparedInvoice([[5, 2], [5, 1], [5, 1]]);
        $document = BillingoResponses::matching($invoice, $this->baseDocument());
        $document['items'] = array_map(
            static fn (array $item): array => [...$item, 'net_amount' => 5, 'vat_amount' => 1.35, 'gross_amount' => 6.35],
            $document['items'],
        );
        $this->created = $document;

        $result = $this->provider()->issue($invoice, $this->credentials(), self::OPERATION_KEY);

        $this->assertSame(InvoiceStatus::Issued, $result->status);
    }

    /** @return array<string, array{list<array{float, float}>}> */
    public static function offsettingItemAmounts(): array
    {
        return [
            'net amounts that cancel each other out' => [[[1000.6, 270.0], [999.4, 270.0]]],
            'vat amounts above the rate rounding that add up' => [[[1000.0, 270.8], [1000.0, 270.8]]],
            'vat amounts that are a whole unit off in opposite directions' => [[[1000.0, 271.0], [1000.0, 269.0]]],
        ];
    }

    /** @param list<array{float, float}> $amounts */
    #[DataProvider('offsettingItemAmounts')]
    public function test_item_amounts_cannot_offset_each_other_under_the_same_vat_rate(array $amounts): void
    {
        $invoice = $this->preparedInvoice([[1000, 270], [1000, 270]]);
        $document = BillingoResponses::matching($invoice, $this->baseDocument());

        foreach ($amounts as $position => [$net, $vat]) {
            $document['items'][$position] = [...$document['items'][$position], 'net_amount' => $net, 'vat_amount' => $vat, 'gross_amount' => $net + $vat];
        }

        $this->created = $document;

        $result = $this->provider()->issue($invoice, $this->credentials(), self::OPERATION_KEY);

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('provider_items_mismatch', $result->messageCode);
    }

    public function test_the_measured_item_amounts_of_one_rate_are_accepted(): void
    {
        $invoice = $this->preparedInvoice([[999, 270], [83, 22]]);
        $document = BillingoResponses::matching($invoice, $this->baseDocument());
        $document['items'][0] = [...$document['items'][0], 'net_amount' => 999, 'vat_amount' => 269.73, 'gross_amount' => 1268.73];
        $document['items'][1] = [...$document['items'][1], 'net_amount' => 83.25, 'vat_amount' => 22.48, 'gross_amount' => 105.73];
        $this->created = $document;

        $result = $this->provider()->issue($invoice, $this->credentials(), self::OPERATION_KEY);

        $this->assertSame(InvoiceStatus::Issued, $result->status);
    }

    /** @return array<string, array{float, float}> */
    public static function manyOffsettingItems(): array
    {
        return [
            'net amounts a little off in opposite directions' => [0.4, 0.0],
            'vat amounts a little off in opposite directions' => [0.0, 0.9],
        ];
    }

    #[DataProvider('manyOffsettingItems')]
    public function test_many_small_offsetting_item_deviations_do_not_add_up_to_an_accepted_document(float $netShift, float $vatShift): void
    {
        $invoice = $this->preparedInvoice(array_fill(0, 8, [100, 27]));
        $document = BillingoResponses::matching($invoice, $this->baseDocument());

        foreach ($document['items'] as $position => $item) {
            $sign = $position % 2 === 0 ? 1 : -1;
            $net = 100 + $sign * $netShift;
            $vat = 27 + $sign * $vatShift;
            $document['items'][$position] = [...$item, 'net_amount' => $net, 'vat_amount' => $vat, 'gross_amount' => $net + $vat];
        }

        $this->created = $document;

        $result = $this->provider()->issue($invoice, $this->credentials(), self::OPERATION_KEY);

        $this->assertSame(InvoiceStatus::Uncertain, $result->status);
        $this->assertSame('provider_items_mismatch', $result->messageCode);
    }

    public function test_an_item_whose_gross_is_not_its_net_plus_vat_is_not_accepted(): void
    {
        $invoice = $this->preparedInvoice();
        $this->created = [...BillingoResponses::matching($invoice, $this->baseDocument()), 'items' => [self::itemWith(['gross_amount' => 1270.4])]];

        $result = $this->provider()->issue($invoice, $this->credentials(), self::OPERATION_KEY);

        $this->assertSame('provider_items_mismatch', $result->messageCode);
    }

    public function test_issuing_without_an_installation_id_is_rejected_before_any_document_is_sent(): void
    {
        $invoice = $this->preparedInvoice();
        config(['invoicing-billingo.installation_id' => null]);

        try {
            $this->provider()->issue($invoice, $this->credentials(), self::OPERATION_KEY);
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('unsupported_invoice_data', $rejection->reason);
            $this->assertSame(['installation_id'], $rejection->details);
        }

        Http::assertNotSent(fn (ClientRequest $request): bool => $request->method() === 'POST');
    }

    public function test_the_installation_id_is_part_of_the_vendor_reference_but_legacy_documents_are_still_found(): void
    {
        $invoice = $this->preparedInvoice();
        $mappings = $this->app->make(BillingoTenantMappingDirectory::class);
        $this->assertNotSame($mappings->vendorIdForInvoice($invoice), $mappings->legacyVendorIdForInvoice($invoice));
        config(['invoicing-billingo.installation_id' => 'another-install']);
        $this->assertNotSame($mappings->vendorIdForInvoice($invoice), $mappings->legacyVendorIdForInvoice($invoice));

        $this->vendorDocuments[$mappings->legacyVendorIdForInvoice($invoice)] = BillingoResponses::matching($invoice, $this->baseDocument());

        $result = $this->provider()->reconcile($invoice, $this->credentials(), self::OPERATION_KEY);

        $this->assertSame(InvoiceStatus::Issued, $result->status);
        $this->assertSame('4242', $result->providerInvoiceId);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function foreignPartners(): array
    {
        return [
            'another name' => [['id' => 303, 'name' => 'Somebody Else', 'taxcode' => '12345678-1-42']],
            'another tax number' => [['id' => 303, 'name' => 'Test Buyer', 'taxcode' => '87654321-1-42']],
            'no tax number at the provider' => [['id' => 303, 'name' => 'Test Buyer']],
            'an unreadable partner' => [['id' => 303]],
        ];
    }

    /** @param array<string, mixed> $partner */
    #[DataProvider('foreignPartners')]
    public function test_a_mapped_partner_that_does_not_match_the_buyer_is_rejected_before_any_document_is_sent(array $partner): void
    {
        $invoice = $this->preparedInvoice();
        $this->partner = $partner;

        try {
            $this->provider()->issue($invoice, $this->credentials(), self::OPERATION_KEY);
            $this->fail('Expected a definitive rejection.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('partner_data_mismatch', $rejection->reason);
        }

        Http::assertNotSent(fn (ClientRequest $request): bool => $request->method() === 'POST');
    }

    public function test_saving_a_partner_checks_it_against_the_buyer_and_writes_an_audit_entry(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        config(['invoicing.providers.billingo' => BillingoInvoiceProvider::class]);
        $this->app->make(InvoiceProviderSettingsDirectory::class)->select('billingo', ['api_key' => 'test-api-key']);
        $invoiceId = (int) $this->actingAs($manager)->postJson(route('invoicing.store'), $this->invoicePayload())->assertCreated()->json('invoice.id');

        Http::fake(['https://api.billingo.hu/v3/partners/303' => fn () => Http::response($this->partner)]);
        $this->partner = ['id' => 303, 'name' => 'Somebody Else'];
        $this->actingAs($manager)->putJson(route('invoicing.billingo.partners.save', ['invoiceId' => $invoiceId]), ['partner_id' => '303'])
            ->assertUnprocessable()->assertJsonValidationErrors(['partner_id']);
        $this->assertSame(0, DB::table('invoicing_billingo_partner_mappings')->count());

        $this->partner = ['id' => 303, 'name' => ' kiss  ANNA '];
        $this->actingAs($manager)->putJson(route('invoicing.billingo.partners.save', ['invoiceId' => $invoiceId]), ['partner_id' => '303'])->assertOk();

        $entry = DB::table('core_audit_logs')->where('action', 'invoicing.billingo.partner_saved')->first();
        $this->assertNotNull($entry);
        $this->assertSame($tenantId, (int) $entry->tenant_id);
        $this->assertSame($manager->id, (int) $entry->actor_id);
    }

    public function test_every_billingo_setting_change_is_audited_without_secrets(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->putJson(route('invoicing.billingo.settings.save'), ['invoice_block_id' => '101', 'seller_bank_account_id' => '202'])->assertOk();
        $this->actingAs($manager)->putJson(route('invoicing.billingo.settings.save'), ['invoice_block_id' => '111', 'seller_bank_account_id' => '202'])->assertOk();
        $this->actingAs($manager)->postJson(route('invoicing.billingo.vat-mappings.create'), ['vat_rate_code' => 'HU_STANDARD', 'rate_basis_points' => 2700, 'billingo_vat_code' => '27%'])->assertCreated();
        $this->actingAs($manager)->deleteJson(route('invoicing.billingo.vat-mappings.delete', ['vatRateCode' => 'HU_STANDARD']))->assertNoContent();

        $actions = DB::table('core_audit_logs')->where('action', 'like', 'invoicing.billingo.%')->orderBy('id')->pluck('action')->all();
        $this->assertSame([
            'invoicing.billingo.settings_saved',
            'invoicing.billingo.settings_saved',
            'invoicing.billingo.vat_mapping_saved',
            'invoicing.billingo.vat_mapping_deleted',
        ], $actions);
        $second = DB::table('core_audit_logs')->where('action', 'invoicing.billingo.settings_saved')->orderByDesc('id')->first();
        $context = json_decode((string) $second->context, true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame('101', $context['previous_invoice_block_id']);
        $this->assertSame('111', $context['invoice_block_id']);
    }

    /** @return array<string, array{string, int, bool}> */
    public static function vatMappings(): array
    {
        return [
            'a matching percentage' => ['27%', 2700, true],
            'a percentage for another rate' => ['27%', 1800, false],
            'a reduced percentage for the standard rate' => ['5%', 2700, false],
            'an exemption code at zero' => ['AAM', 0, true],
            'an exemption code for a positive rate' => ['AAM', 2700, false],
            'an unknown code' => ['99%', 9900, false],
        ];
    }

    #[DataProvider('vatMappings')]
    public function test_a_vat_mapping_is_accepted_only_when_the_billingo_code_matches_the_rate(string $code, int $basisPoints, bool $accepted): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($manager)->postJson(route('invoicing.billingo.vat-mappings.create'), [
            'vat_rate_code' => 'RATE', 'rate_basis_points' => $basisPoints, 'billingo_vat_code' => $code,
        ]);

        if ($accepted) {
            $response->assertCreated();
            $this->assertSame(1, DB::table('invoicing_billingo_vat_mappings')->count());

            return;
        }

        $response->assertUnprocessable()->assertJsonValidationErrors(['billingo_vat_code']);
        $this->assertSame(0, DB::table('invoicing_billingo_vat_mappings')->count());
    }

    public function test_the_settings_routes_are_unavailable_while_the_provider_flag_is_off_for_the_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->disableFeature('invoicing-billingo.provider');

        $this->actingAs($manager)->getJson(route('invoicing.billingo.settings'))->assertNotFound();
        $this->actingAs($manager)->putJson(route('invoicing.billingo.settings.save'), ['invoice_block_id' => '101', 'seller_bank_account_id' => '202'])->assertNotFound();
        $this->assertFalse($this->app->make(BillingoInvoiceProvider::class)->isAvailableForCurrentTenant());
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function diverge(array $document, array $override): array
    {
        foreach ($override as $key => $value) {
            if ($value === null) {
                unset($document[$key]);
            } elseif (is_array($value) && is_array($document[$key] ?? null) && $key === 'summary') {
                $document[$key] = [...$document[$key], ...$value];
            } else {
                $document[$key] = $value;
            }
        }

        return $document;
    }

    /** @return array<string, mixed> */
    private function baseDocument(): array
    {
        return ['partner' => ['id' => 303, 'name' => 'Test Buyer']]
            + BillingoResponses::invoice(4242, 'FT-2026-4242', false, CarbonImmutable::today('Europe/Budapest')->toDateString());
    }

    private function provider(): BillingoInvoiceProvider
    {
        return $this->app->make(BillingoInvoiceProvider::class);
    }

    private function credentials(): InvoiceProviderCredentials
    {
        return new InvoiceProviderCredentials('billingo', ['api_key' => 'test-api-key']);
    }

    /**
     * @param  list<array{int, int}>  $lines
     */
    private function preparedInvoice(array $lines = [[1000, 270]]): InvoiceData
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $invoice = $this->invoice($tenantId, $lines);
        $mappings = $this->app->make(BillingoTenantMappingDirectory::class);
        $mappings->saveSettings('101', '202');
        $mappings->mapBuyer($invoice, '303');
        $mappings->mapVatRate('HU_STANDARD', 2700, '27%');

        Http::fake([
            'https://api.billingo.hu/v3/document-blocks*' => Http::response(['data' => [['id' => 101, 'name' => 'Block', 'prefix' => 'FT']], 'last_page' => 1]),
            'https://api.billingo.hu/v3/bank-accounts/202' => Http::response(['account_number' => '11111111-22222222-33333333']),
            'https://api.billingo.hu/v3/bank-accounts*' => Http::response(['data' => [['id' => 202, 'name' => 'Main', 'currency' => 'HUF', 'account_number' => '11111111-22222222-33333333']], 'last_page' => 1]),
            'https://api.billingo.hu/v3/organization-settings/profile' => Http::response([
                'name' => 'Invoice Store Ltd.',
                'tax_code' => '12345678-2-42',
                'address' => ['country_code' => 'HU', 'post_code' => '6720', 'city' => 'Szeged', 'address' => 'Test utca 1'],
            ]),
            'https://api.billingo.hu/v3/partners/303' => fn () => Http::response($this->partner),
            'https://api.billingo.hu/v3/documents/vendor/*' => fn (ClientRequest $request) => isset($this->vendorDocuments[basename($request->url())])
                ? Http::response($this->vendorDocuments[basename($request->url())])
                : Http::response([], 404),
            'https://api.billingo.hu/v3/documents' => function (ClientRequest $request) {
                $this->vendorDocuments[(string) $request['vendor_id']] = $this->created;

                return Http::response($this->created);
            },
        ]);
        $fingerprint = $this->app->make(BillingoSellerProfileVerifier::class)->verify($invoice->seller, $this->credentials(), '101', '202');
        $mappings->markSellerVerified($fingerprint);

        return $invoice;
    }

    /**
     * @param  list<array{int, int}>  $lines
     */
    private function invoice(int $tenantId, array $lines = [[1000, 270]]): InvoiceData
    {
        $net = array_sum(array_column($lines, 0));
        $vat = array_sum(array_column($lines, 1));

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
            netTotal: $net,
            vatTotal: $vat,
            grossTotal: $net + $vat,
            note: null,
            actorId: 1,
            createdAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            updatedAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            lines: array_map(
                static fn (array $amounts, int $index): InvoiceLineData => new InvoiceLineData($index + 1, $index === 0 ? 'Test line' : 'Test line '.($index + 1), '1', $amounts[0], 2700, $amounts[0], $amounts[1], $amounts[0] + $amounts[1], 'db', 'HU_STANDARD', VatTreatment::Standard),
                $lines,
                array_keys($lines),
            ),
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

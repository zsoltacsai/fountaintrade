<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingSzamlazz\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderPreflight;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingSzamlazz\Exceptions\UnsupportedInvoiceData;
use FountainTrade\InvoicingSzamlazz\Providers\SzamlazzInvoiceProvider;
use FountainTrade\InvoicingSzamlazz\Services\AgentXmlMapper;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SzamlazzProviderTest extends TestCase
{
    public function test_uncertain_reconciliation_sends_multipart_xml_query_without_resending_an_invoice(): void
    {
        Http::fake(['www.szamlazz.hu/*' => Http::response('<szamla xmlns="http://www.szamlazz.hu/szamla"><alap><szamlaszam>V-1</szamlaszam><tipus>SZ</tipus><kelt>2026-12-03</kelt></alap></szamla>')]);
        $provider = app(SzamlazzInvoiceProvider::class);
        $invoice = new InvoiceData(1, 1, InvoiceStatus::Uncertain, 'Buyer', '123', 'HU', '1000', 'Budapest', 'Main 1', 'HUF', 100, 27, 127, null, null, now()->toImmutable(), now()->toImmutable(), [], 'V-1');

        $result = $provider->reconcile($invoice, $this->credentials(), 'operation-123');

        self::assertSame(InvoiceStatus::Issued, $result->status);
        self::assertSame('2026-12-03', $result->invoiceDate?->toDateString());
        Http::assertSent(fn ($request): bool => str_contains($request->body(), 'action-szamla_agent_xml') && str_contains($request->body(), 'V-1') && str_contains($request->body(), 'operation-123') && ! str_contains($request->body(), 'action-xmlagentxmlfile'));
    }

    public function test_reconcile_xml_validates_against_the_official_xsd(): void
    {
        $resolver = $this->createStub(VatRateResolver::class);
        $xml = (new AgentXmlMapper($resolver))->mapReconcile('V-1', 'operation-123', 'agent-secret');
        $document = new \DOMDocument;

        self::assertTrue($document->loadXML($xml));
        self::assertTrue($document->schemaValidate(__DIR__.'/Fixtures/xmlszamlaxml.xsd'));
    }

    public function test_uncertain_reconciliation_uses_the_external_operation_key_before_invoice_number_is_known(): void
    {
        Http::fake(['www.szamlazz.hu/*' => Http::response('<szamla xmlns="http://www.szamlazz.hu/szamla"><alap><szamlaszam>V-2</szamlaszam><tipus>SZ</tipus><kelt>2026-12-04</kelt></alap></szamla>')]);
        $provider = app(SzamlazzInvoiceProvider::class);
        $invoice = new InvoiceData(2, 1, InvoiceStatus::Uncertain, 'Buyer', '123', 'HU', '1000', 'Budapest', 'Main 1', 'HUF', 100, 27, 127, null, null, now()->toImmutable(), now()->toImmutable(), []);

        $result = $provider->reconcile($invoice, $this->credentials(), 'operation-456');

        self::assertSame(InvoiceStatus::Issued, $result->status);
        self::assertSame('V-2', $result->invoiceNumber);
        self::assertSame('2026-12-04', $result->invoiceDate?->toDateString());
        Http::assertSent(fn ($request): bool => str_contains($request->body(), 'action-szamla_agent_xml') && str_contains($request->body(), 'szamlaKulsoAzon') && str_contains($request->body(), 'operation-456') && ! str_contains($request->body(), 'action-xmlagentxmlfile'));
    }

    public function test_reconcile_keeps_a_document_type_mismatch_uncertain(): void
    {
        Http::fake(['www.szamlazz.hu/*' => Http::response('<szamla xmlns="http://www.szamlazz.hu/szamla"><alap><szamlaszam>V-3</szamlaszam><tipus>SZ</tipus><kelt>2026-12-05</kelt></alap></szamla>')]);
        $provider = app(SzamlazzInvoiceProvider::class);
        $invoice = new InvoiceData(3, 1, InvoiceStatus::Uncertain, 'Buyer', '123', 'HU', '1000', 'Budapest', 'Main 1', 'HUF', 100, 27, 127, null, null, now()->toImmutable(), now()->toImmutable(), [], type: InvoiceType::Storno);

        $result = $provider->reconcile($invoice, $this->credentials(), 'operation-789');

        self::assertSame(InvoiceStatus::Uncertain, $result->status);
        self::assertSame('document_type_mismatch', $result->messageCode);
        self::assertNull($result->invoiceDate);
    }

    public function test_reconcile_keeps_an_invalid_provider_invoice_date_uncertain(): void
    {
        Http::fake(['www.szamlazz.hu/*' => Http::response('<szamla xmlns="http://www.szamlazz.hu/szamla"><alap><szamlaszam>V-4</szamlaszam><tipus>SZ</tipus><kelt>2026-02-31</kelt></alap></szamla>')]);
        $provider = app(SzamlazzInvoiceProvider::class);
        $invoice = new InvoiceData(4, 1, InvoiceStatus::Uncertain, 'Buyer', '123', 'HU', '1000', 'Budapest', 'Main 1', 'HUF', 100, 27, 127, null, null, now()->toImmutable(), now()->toImmutable(), []);

        $result = $provider->reconcile($invoice, $this->credentials(), 'operation-901');

        self::assertSame(InvoiceStatus::Uncertain, $result->status);
        self::assertSame('invalid_invoice_date', $result->messageCode);
        self::assertNull($result->invoiceDate);
    }

    public function test_issue_is_disabled_before_validation_or_network_until_provider_preflight_is_complete(): void
    {
        Http::fake();
        $provider = app(SzamlazzInvoiceProvider::class);
        $invoice = new InvoiceData(1, 1, InvoiceStatus::Uncertain, 'Buyer', null, 'HU', null, null, null, 'HUF', 100, 27, 127, null, null, now()->toImmutable(), now()->toImmutable(), []);

        try {
            $provider->issue($invoice, $this->credentials(), 'operation-invalid-123456');
            self::fail('Expected disabled provider issue.');
        } catch (InvoiceProviderRejected $rejection) {
            self::assertSame('unsupported_invoice_data', $rejection->reason);
            self::assertSame(['provider_issue_disabled_until_account_seller_and_legal_contract_are_verified'], $rejection->details);
        }

        Http::assertNothingSent();
    }

    public function test_the_two_reduced_hungarian_rates_map_to_their_own_provider_codes(): void
    {
        $rates = $this->createMock(VatRateResolver::class);
        $rates->method('find')->willReturnCallback(static fn (string $country, string $code, CarbonImmutable $date): VatRateData => new VatRateData(
            'HU',
            $code,
            'VAT',
            'VAT',
            $code === 'reduced_1' ? 1800 : 500,
            VatTreatment::Reduced,
            CarbonImmutable::parse('2009-07-01'),
        ));
        $mapper = new AgentXmlMapper($rates);
        $eighteen = $this->completeInvoice(new InvoiceLineData(1, 'Line', '1', 100, 1800, 100, 18, 118, 'piece', 'reduced_1'));
        $five = $this->completeInvoice(new InvoiceLineData(1, 'Line', '1', 100, 500, 100, 5, 105, 'piece', 'reduced_2'));

        self::assertStringContainsString('<afakulcs>18</afakulcs>', $mapper->mapIssue($eighteen, 'operation-18-123456', 'agent-key', 'TST'));
        self::assertStringContainsString('<afakulcs>5</afakulcs>', $mapper->mapIssue($five, 'operation-5-1234567', 'agent-key', 'TST'));
    }

    public function test_zero_tax_code_fails_closed_without_network_request(): void
    {
        Http::fake();
        $resolver = $this->createMock(VatRateResolver::class);
        $resolver->expects(self::never())
            ->method('find')
            ->with('HU', 'zero', self::isInstanceOf(CarbonImmutable::class));
        $this->app->instance(VatRateResolver::class, $resolver);
        $invoice = $this->completeInvoice(new InvoiceLineData(1, 'Line', '1', 100, 0, 100, 0, 100, 'piece', 'zero'));
        $mapper = new AgentXmlMapper($resolver);

        try {
            $mapper->assertIssueable($invoice);
            self::fail('Expected unsupported tax code.');
        } catch (UnsupportedInvoiceData $exception) {
            self::assertStringContainsString('vat', $exception->reason);
        }
        Http::assertNothingSent();
    }

    public function test_mapper_issue_xml_uses_documented_section_order_and_operation_key(): void
    {
        $resolver = $this->createMock(VatRateResolver::class);
        $resolver->expects(self::exactly(2))
            ->method('find')
            ->with('HU', 'standard', self::isInstanceOf(CarbonImmutable::class))
            ->willReturn(new VatRateData(
                'HU', 'standard', 'Standard', 'Standard', 2700, VatTreatment::Standard, CarbonImmutable::parse('2026-01-01'),
            ));
        $xml = (new AgentXmlMapper($resolver))->mapIssue($this->completeInvoice(), 'operation-xml-1', 'agent-secret', 'A');
        $document = new \DOMDocument;
        self::assertTrue($document->loadXML($xml));
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('s', 'http://www.szamlazz.hu/xmlszamla');
        $sections = $xpath->query('/s:xmlszamla/*');
        self::assertNotFalse($sections);
        self::assertSame(['beallitasok', 'fejlec', 'elado', 'vevo', 'tetelek'], array_map(static fn (\DOMNameSpaceNode|\DOMNode $node): string => $node->localName, iterator_to_array($sections)));
        self::assertSame('operation-xml-1', $xpath->evaluate('string(/s:xmlszamla/s:beallitasok/s:szamlaKulsoAzon)'));
        self::assertSame('A', $xpath->evaluate('string(/s:xmlszamla/s:fejlec/s:szamlaszamElotag)'));
        self::assertSame('27', $xpath->evaluate('string(/s:xmlszamla/s:tetelek/s:tetel/s:afakulcs)'));
        $nodes = $xpath->query('//*[namespace-uri() != "http://www.szamlazz.hu/xmlszamla"]');
        self::assertNotFalse($nodes);
        self::assertSame(0, $nodes->length);
    }

    public function test_issue_xml_validates_against_the_official_xsd(): void
    {
        $resolver = $this->createMock(VatRateResolver::class);
        $resolver->expects(self::exactly(2))
            ->method('find')
            ->with('HU', 'standard', self::isInstanceOf(CarbonImmutable::class))
            ->willReturn(new VatRateData(
                'HU', 'standard', 'Standard', 'Standard', 2700, VatTreatment::Standard, CarbonImmutable::parse('2026-01-01'),
            ));
        $xml = (new AgentXmlMapper($resolver))->mapIssue($this->completeInvoice(), 'operation-xml-1', 'agent-secret', 'A');
        $document = new \DOMDocument;

        self::assertTrue($document->loadXML($xml));
        self::assertTrue($document->schemaValidate(__DIR__.'/Fixtures/xmlszamla.xsd'));
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('s', 'http://www.szamlazz.hu/xmlszamla');
        self::assertSame('A', $xpath->evaluate('string(/s:xmlszamla/s:fejlec/s:szamlaszamElotag)'));
    }

    public function test_pdf_query_xml_validates_against_the_official_xsd(): void
    {
        $resolver = $this->createStub(VatRateResolver::class);
        $xml = (new AgentXmlMapper($resolver))->mapPdfQuery('V-1', 'agent-secret');
        $document = new \DOMDocument;

        self::assertTrue($document->loadXML($xml));
        self::assertTrue($document->schemaValidate(__DIR__.'/Fixtures/xmlszamlapdf.xsd'));
    }

    public function test_issue_capability_remains_disabled_until_preflight_is_complete(): void
    {
        Http::fake();
        $provider = app(SzamlazzInvoiceProvider::class);
        self::assertFalse($provider->supportsOperation(InvoiceOperation::Issue));
        self::assertFalse($provider->supportsOperation(InvoiceOperation::Modification));
        self::assertFalse($provider->supportsOperation(InvoiceOperation::Storno));
        Http::assertNothingSent();
    }

    public function test_local_preflight_accepts_complete_normal_issue_without_network_access(): void
    {
        Http::fake();
        $rates = $this->createStub(VatRateResolver::class);
        $rates->method('find')->willReturn(new VatRateData(
            'HU', 'standard', 'Standard', 'Standard', 2700, VatTreatment::Standard, CarbonImmutable::parse('2026-01-01'),
        ));
        $this->app->instance(VatRateResolver::class, $rates);
        $provider = app(SzamlazzInvoiceProvider::class);

        self::assertInstanceOf(InvoiceProviderPreflight::class, $provider);
        self::assertTrue($provider->isLocallyReady($this->completeInvoice(), InvoiceOperation::Issue, null, $this->credentials()));
        self::assertFalse($provider->supportsOperation(InvoiceOperation::Issue));
        Http::assertNothingSent();
    }

    public function test_local_preflight_rejects_missing_agent_key_and_unsupported_operation(): void
    {
        Http::fake();
        $provider = app(SzamlazzInvoiceProvider::class);
        $credentials = new InvoiceProviderCredentials('szamlazz', []);

        self::assertFalse($provider->isLocallyReady($this->completeInvoice(), InvoiceOperation::Issue, null, $credentials));
        self::assertFalse($provider->isLocallyReady(
            $this->completeInvoice(),
            InvoiceOperation::Issue,
            null,
            new InvoiceProviderCredentials('szamlazz', ['agent_key' => 'secret-value', 'invoice_prefix' => 'LONGPREFIX']),
        ));
        self::assertFalse($provider->isLocallyReady($this->completeInvoice(), InvoiceOperation::Modification, null, $this->credentials()));
        Http::assertNothingSent();
    }

    private function completeInvoice(?InvoiceLineData $line = null, InvoiceStatus $status = InvoiceStatus::Draft): InvoiceData
    {
        return new InvoiceData(9, 1, $status, 'A&B', null, 'HU', '1051', 'Budapest', 'Main 1', 'HUF', 100, 27, 127, null, null, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-01'), [$line ?? new InvoiceLineData(1, 'A&B', '1', 100, 2700, 100, 27, 127, 'piece', 'standard')], seller: new InvoiceSellerSnapshot('Seller', null, 'company', '12345678-2-42', null, null, null, null, 'general', 'HU', '1051', 'Budapest', 'Main', 'utca', '1', null, null, null, null, null, null, 'transfer', 8), fulfillmentDate: CarbonImmutable::parse('2026-12-01'), dueDate: CarbonImmutable::parse('2026-12-08'), paymentMethod: 'transfer', languageCode: 'hu', invoiceDate: CarbonImmutable::parse('2026-12-01'), buyerStreet: 'Main', buyerHouseNumber: '1');
    }

    public function test_credentials_are_masked_and_http_failures_do_not_expose_provider_body(): void
    {
        $credentials = $this->credentials();
        self::assertStringNotContainsString('secret-value', (string) json_encode($credentials));
        Http::fake(['www.szamlazz.hu/*' => Http::response('[ERR] secret-value ---------- [CEG:57]', 422)]);
        $provider = app(SzamlazzInvoiceProvider::class);

        try {
            $provider->fetchPdf('V-1', $credentials);
            self::fail('Expected provider failure.');
        } catch (\RuntimeException $exception) {
            self::assertStringNotContainsString('secret-value', $exception->getMessage());
            self::assertStringContainsString('422', $exception->getMessage());
        }
    }

    public function test_provider_error_body_is_rejected_even_with_http_success_status(): void
    {
        Http::fake(['www.szamlazz.hu/*' => Http::response('[ERR] secret-value ---------- [CEG:7]', 200)]);
        $provider = app(SzamlazzInvoiceProvider::class);

        try {
            $provider->fetchPdf('V-1', $this->credentials());
            self::fail('Expected provider failure.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Számlázz.hu request failed with provider code 7.', $exception->getMessage());
        }
    }

    public function test_unrecognized_reconcile_response_remains_uncertain(): void
    {
        Http::fake(['www.szamlazz.hu/*' => Http::response('not xml')]);
        $provider = app(SzamlazzInvoiceProvider::class);
        $invoice = new InvoiceData(1, 1, InvoiceStatus::Uncertain, 'Buyer', '123', 'HU', '1000', 'Budapest', 'Main 1', 'HUF', 100, 27, 127, null, null, now()->toImmutable(), now()->toImmutable(), [], 'V-1');

        self::assertSame(InvoiceStatus::Uncertain, $provider->reconcile($invoice, $this->credentials(), 'operation-456')->status);
    }

    public function test_connection_check_performs_a_request_and_capabilities_match_fail_closed_operations(): void
    {
        Http::fake(['www.szamlazz.hu/*' => Http::response('', 200)]);
        $provider = app(SzamlazzInvoiceProvider::class);

        self::assertTrue($provider->testConnection($this->credentials()));
        self::assertFalse($provider->supportsOperation(InvoiceOperation::Issue));
        Http::assertSentCount(1);
    }

    public function test_provider_is_not_selectable_until_the_contract_supports_document_issuance(): void
    {
        self::assertNotContains('szamlazz', app(InvoiceProviderRegistry::class)->availableCodes());
    }

    private function credentials(): InvoiceProviderCredentials
    {
        return new InvoiceProviderCredentials('szamlazz', ['agent_key' => 'secret-value', 'invoice_prefix' => 'A']);
    }
}

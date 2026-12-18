<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Incoming;

use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceReader;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceUnreadable;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class IncomingInvoiceReaderTest extends TestCase
{
    public function test_it_reads_the_lines_the_vat_summary_and_the_totals_into_minor_units(): void
    {
        $xml = FakeNavOnlineInvoice::inboundXml($this->entry(), [
            ['description' => 'Konzultáció', 'net' => '1000.00', 'rate' => '0.2700'],
            ['description' => 'Utazás', 'net' => '240.00', 'rate' => '0.0500'],
        ]);

        $data = (new IncomingInvoiceReader)->read($xml);

        $this->assertSame('SZ-00001', $data->invoiceNumber);
        $this->assertSame('HUF', $data->currencyCode);
        $this->assertSame('2026-12-01', $data->deliveryDate);
        $this->assertSame('TRANSFER', $data->paymentMethod);
        $this->assertSame(1240, $data->netMinor);
        $this->assertSame(282, $data->vatMinor);
        $this->assertSame(1522, $data->grossMinor);
        $this->assertCount(2, $data->lines);
        $this->assertSame('Konzultáció', $data->lines[0]->description);
        $this->assertSame(2700, $data->lines[0]->vatRateBasisPoints);
        $this->assertSame(1000, $data->lines[0]->netMinor);
        $this->assertSame(270, $data->lines[0]->vatMinor);
        $this->assertSame(1270, $data->lines[0]->grossMinor);
        $this->assertSame(500, $data->lines[1]->vatRateBasisPoints);
        $this->assertSame(240, $data->lines[1]->netMinor);
        $this->assertCount(2, $data->vatSummaries);
        $this->assertSame([2700, 500], array_map(static fn ($summary): ?int => $summary->vatRateBasisPoints, $data->vatSummaries));
        $this->assertSame(array_sum(array_map(static fn ($line): int => $line->netMinor, $data->lines)), $data->netMinor);
    }

    public function test_it_reads_the_supplier_address_of_a_detailed_address(): void
    {
        $xml = FakeNavOnlineInvoice::inboundXml($this->entry(), [['description' => 'Díj', 'net' => '1000.00', 'rate' => '0.2700']]);

        $this->assertSame('1051 Budapest, Fő utca 12', (new IncomingInvoiceReader)->read($xml)->supplierAddress);
    }

    public function test_it_reads_a_simple_and_a_foreign_supplier_address_and_tolerates_none(): void
    {
        $xml = FakeNavOnlineInvoice::inboundXml($this->entry(), [['description' => 'Díj', 'net' => '1000.00', 'rate' => '0.2700']]);
        $detailed = (string) preg_replace('~<supplierAddress>.*?</supplierAddress>~s', '', $xml);
        $simple = str_replace('</supplierName>', '</supplierName><supplierAddress><base:simpleAddress><base:countryCode>AT</base:countryCode><base:postalCode>1010</base:postalCode><base:city>Wien</base:city><base:additionalAddressDetail>Ring 1</base:additionalAddressDetail></base:simpleAddress></supplierAddress>', $detailed);

        $this->assertNull((new IncomingInvoiceReader)->read($detailed)->supplierAddress);
        $this->assertSame('AT, 1010 Wien, Ring 1', (new IncomingInvoiceReader)->read($simple)->supplierAddress);
    }

    public function test_it_reads_the_modification_marker_and_the_referenced_invoice(): void
    {
        $xml = FakeNavOnlineInvoice::inboundXml([...$this->entry(), 'original' => 'SZ-00000', 'modificationIndex' => 2], [['description' => 'Jóváírás', 'net' => '-500.00', 'rate' => '0.2700']]);

        $data = (new IncomingInvoiceReader)->read($xml);

        $this->assertSame('SZ-00000', $data->originalInvoiceNumber);
        $this->assertSame(2, $data->modificationIndex);
        $this->assertSame(-500, $data->netMinor);
    }

    public function test_a_foreign_currency_invoice_keeps_its_own_currency_and_exponent(): void
    {
        $data = (new IncomingInvoiceReader)->read(FakeNavOnlineInvoice::inboundXml([...$this->entry(), 'currency' => 'EUR'], [['description' => 'Licenc', 'net' => '10.00', 'rate' => '0.0000']]));

        $this->assertSame('EUR', $data->currencyCode);
        $this->assertSame(1000, $data->netMinor);
    }

    public function test_an_exempt_line_is_labelled_instead_of_given_a_rate(): void
    {
        $xml = str_replace('<vatPercentage>0.2700</vatPercentage>', '<vatExemption><case>AAM</case><reason>Alanyi</reason></vatExemption>', FakeNavOnlineInvoice::inboundXml($this->entry(), [['description' => 'Díj', 'net' => '100.00', 'rate' => '0.2700']]));

        $data = (new IncomingInvoiceReader)->read($xml);

        $this->assertNull($data->lines[0]->vatRateBasisPoints);
        $this->assertSame('exemption', $data->lines[0]->vatLabel);
        $this->assertSame('exemption', $data->vatSummaries[0]->vatLabel);
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function unreadable(): iterable
    {
        yield 'not xml' => ['not xml at all', 'xml_invalid'];
        yield 'empty' => ['', 'xml_invalid'];
        yield 'doctype' => ['<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><InvoiceData><invoiceNumber>X</invoiceNumber></InvoiceData>', 'xml_invalid'];
        yield 'no number' => ['<InvoiceData><invoiceMain/></InvoiceData>', 'invoice_number_missing'];
        yield 'no currency' => ['<InvoiceData><invoiceNumber>X-1</invoiceNumber><invoiceMain><invoice><invoiceHead><invoiceDetail/></invoiceHead></invoice></invoiceMain></InvoiceData>', 'currency_missing'];
    }

    #[DataProvider('unreadable')]
    public function test_it_refuses_documents_it_cannot_trust(string $xml, string $reason): void
    {
        try {
            (new IncomingInvoiceReader)->read($xml);
            $this->fail('The document must be refused.');
        } catch (IncomingInvoiceUnreadable $unreadable) {
            $this->assertSame($reason, $unreadable->reason);
        }
    }

    public function test_an_amount_that_is_not_a_number_is_refused(): void
    {
        $xml = str_replace('<lineNetAmount>1000.00</lineNetAmount>', '<lineNetAmount>abc</lineNetAmount>', FakeNavOnlineInvoice::inboundXml($this->entry(), [['description' => 'Díj', 'net' => '1000.00', 'rate' => '0.2700']]));

        $this->expectException(IncomingInvoiceUnreadable::class);
        (new IncomingInvoiceReader)->read($xml);
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function missingGrossAmounts(): array
    {
        return [
            'classic binary float sum' => ['0.10', '0.20', 30],
            'one more cent' => ['0.57', '0.01', 58],
            'beyond float precision' => ['1000000000000000.10', '0.20', 100000000000000030],
            'many digits' => ['123456789012345.67', '0.01', 12345678901234568],
            'negative net' => ['-0.10', '-0.20', -30],
            'mixed signs' => ['-0.30', '0.10', -20],
        ];
    }

    #[DataProvider('missingGrossAmounts')]
    public function test_a_missing_gross_amount_is_the_exact_decimal_sum_of_the_net_and_the_vat(string $net, string $vat, int $expectedGrossMinor): void
    {
        $xml = FakeNavOnlineInvoice::inboundXml([...$this->entry(), 'currency' => 'EUR'], [['description' => 'Díj', 'net' => '1.00', 'rate' => '0.2700']]);
        $xml = (string) preg_replace('~<lineGrossAmountData>.*?</lineGrossAmountData>|<vatRateGrossData>.*?</vatRateGrossData>~s', '', $xml);
        $xml = (string) preg_replace(['~<lineNetAmount>[^<]*</lineNetAmount>~', '~<lineVatAmount>[^<]*</lineVatAmount>~', '~<vatRateNetAmount>[^<]*</vatRateNetAmount>~', '~<vatRateVatAmount>[^<]*</vatRateVatAmount>~'], ['<lineNetAmount>'.$net.'</lineNetAmount>', '<lineVatAmount>'.$vat.'</lineVatAmount>', '<vatRateNetAmount>'.$net.'</vatRateNetAmount>', '<vatRateVatAmount>'.$vat.'</vatRateVatAmount>'], $xml);

        $data = (new IncomingInvoiceReader)->read($xml);

        $this->assertSame($expectedGrossMinor, $data->lines[0]->grossMinor);
        $this->assertSame($expectedGrossMinor, $data->vatSummaries[0]->grossMinor);
    }

    public function test_a_missing_gross_amount_with_a_non_numeric_part_is_refused(): void
    {
        $xml = FakeNavOnlineInvoice::inboundXml($this->entry(), [['description' => 'Díj', 'net' => '1000.00', 'rate' => '0.2700']]);
        $xml = (string) preg_replace('~<lineGrossAmountData>.*?</lineGrossAmountData>~s', '', $xml);
        $xml = str_replace('<lineVatAmount>270.00</lineVatAmount>', '<lineVatAmount>1e3</lineVatAmount>', $xml);

        try {
            (new IncomingInvoiceReader)->read($xml);
            $this->fail('The reader accepted a non numeric amount.');
        } catch (IncomingInvoiceUnreadable $unreadable) {
            $this->assertSame('amount_invalid', $unreadable->reason);
        }
    }

    /**
     * @return array{number: string, supplier: string, supplierName: string, customer: string, issueDate: string, currency: string, original: string|null, modificationIndex: int|null}
     */
    private function entry(): array
    {
        return ['number' => 'SZ-00001', 'supplier' => '11111111', 'supplierName' => 'Beszállító Kft.', 'customer' => '12345678', 'issueDate' => '2026-12-01', 'currency' => 'HUF', 'original' => null, 'modificationIndex' => null];
    }
}

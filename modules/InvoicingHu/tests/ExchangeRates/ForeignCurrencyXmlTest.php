<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\ExchangeRates;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLine;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLineOperation;
use FountainTrade\Invoicing\Contracts\Country\DocumentCorrection;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\DocumentExchangeRate;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataBuilder;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataUnbuildable;
use FountainTrade\InvoicingHu\Providers\InvoicingHuServiceProvider;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesForeignCurrency;
use FountainTrade\InvoicingHu\Tests\Concerns\ValidatesNavXml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ForeignCurrencyXmlTest extends TestCase
{
    use BuildsHungarianDrafts;
    use PreparesForeignCurrency;
    use RefreshDatabase;
    use ValidatesNavXml;

    public function test_a_euro_invoice_carries_the_currency_the_rate_and_the_forint_amounts_per_line_and_rate(): void
    {
        $xml = $this->builder()->build($this->euroDraft($this->tenant()), 'FT-2026/00010');
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $this->assertSame('EUR', $xpath->evaluate('string(//d:invoiceDetail/d:currencyCode)'));
        $this->assertSame('366.200000', $xpath->evaluate('string(//d:invoiceDetail/d:exchangeRate)'));
        $this->assertSame(['1000.00', '200.00'], $this->texts($xpath, '//d:line/d:unitPrice'));
        $this->assertSame(['366200.00', '73240.00'], $this->texts($xpath, '//d:line/d:unitPriceHUF'));
        $this->assertSame(['1000.00', '200.00'], $this->texts($xpath, '//d:line//d:lineNetAmount'));
        $this->assertSame(['366200.00', '73240.00'], $this->texts($xpath, '//d:line//d:lineNetAmountHUF'));
        $this->assertSame(['270.00', '10.00'], $this->texts($xpath, '//d:line//d:lineVatAmount'));
        $this->assertSame(['98874.00', '3662.00'], $this->texts($xpath, '//d:line//d:lineVatAmountHUF'));
        $this->assertSame(['465074.00', '76902.00'], $this->texts($xpath, '//d:line//d:lineGrossAmountNormalHUF'));
        $this->assertSame(['98874.00', '3662.00'], $this->texts($xpath, '//d:summaryByVatRate//d:vatRateVatAmountHUF'));
        $this->assertSame('1200.00', $xpath->evaluate('string(//d:summaryNormal/d:invoiceNetAmount)'));
        $this->assertSame('439440.00', $xpath->evaluate('string(//d:summaryNormal/d:invoiceNetAmountHUF)'));
        $this->assertSame('102536.00', $xpath->evaluate('string(//d:summaryNormal/d:invoiceVatAmountHUF)'));
        $this->assertSame('541976.00', $xpath->evaluate('string(//d:summaryGrossData/d:invoiceGrossAmountHUF)'));
    }

    public function test_the_forint_invoice_stays_byte_identical_in_its_currency_fields(): void
    {
        $xml = $this->builder()->build($this->draft(['tenantId' => $this->tenant()]), 'FT-2026/00011');
        $xpath = $this->xpath($xml);

        $this->assertSame('HUF', $xpath->evaluate('string(//d:invoiceDetail/d:currencyCode)'));
        $this->assertSame('1', $xpath->evaluate('string(//d:invoiceDetail/d:exchangeRate)'));
        $this->assertSame('1000', $xpath->evaluate('string((//d:line/d:unitPrice)[1])'));
        $this->assertSame('1000', $xpath->evaluate('string((//d:line/d:unitPriceHUF)[1])'));
        $this->assertSame('3370.00', $xpath->evaluate('string(//d:summaryGrossData/d:invoiceGrossAmountHUF)'));
    }

    public function test_a_euro_storno_keeps_the_rate_of_the_original_and_mirrors_the_forint_amounts(): void
    {
        $draft = $this->euroDraft($this->tenant(), type: InvoiceType::Storno);
        $correction = new DocumentCorrection(1, [
            new CorrectionLine(3, 1, CorrectionLineOperation::Modify, new InvoiceLineData(3, 'Consulting', '-1', 100000, 2700, -100000, -27000, -127000, 'db', 'standard', VatTreatment::Standard)),
            new CorrectionLine(4, 2, CorrectionLineOperation::Modify, new InvoiceLineData(4, 'Books', '-1', 20000, 500, -20000, -1000, -21000, 'db', 'reduced_2', VatTreatment::Reduced)),
        ]);

        $xml = $this->builder()->buildCorrection($draft, 'FT-2026/00012', 'FT-2026/00010', $correction);
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $this->assertSame('366.200000', $xpath->evaluate('string(//d:invoiceDetail/d:exchangeRate)'));
        $this->assertSame(['-366200.00', '-73240.00'], $this->texts($xpath, '//d:line//d:lineNetAmountHUF'));
        $this->assertSame('-102536.00', $xpath->evaluate('string(//d:summaryNormal/d:invoiceVatAmountHUF)'));
        $this->assertSame('-1200.00', $xpath->evaluate('string(//d:summaryNormal/d:invoiceNetAmount)'));
    }

    public function test_a_foreign_invoice_without_a_declared_rate_basis_cannot_be_built(): void
    {
        [$tenantId] = $this->foreignTenant();

        $this->expectException(InvoiceDataUnbuildable::class);
        $this->expectExceptionMessage('exchange_rate_source: basis_not_declared');
        $this->builder()->build($this->euroDraft($tenantId), 'FT-2026/00013');
    }

    private function tenant(): int
    {
        [$tenantId] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'mnb');

        return $tenantId;
    }

    private function euroDraft(int $tenantId, InvoiceType $type = InvoiceType::Normal): DocumentDraft
    {
        $sign = $type === InvoiceType::Normal ? 1 : -1;

        return $this->draft([
            'tenantId' => $tenantId,
            'type' => $type,
            'originalInvoiceId' => $type === InvoiceType::Normal ? null : 5,
            'currencyCode' => 'EUR',
            'exchangeRate' => new DocumentExchangeRate('366.200000', 'mnb', CarbonImmutable::parse('2026-12-14')),
            'netTotal' => 120000 * $sign,
            'vatTotal' => 28000 * $sign,
            'grossTotal' => 148000 * $sign,
            'lines' => [
                new InvoiceLineData(1, 'Consulting', '1', 100000, 2700, 100000 * $sign, 27000 * $sign, 127000 * $sign, 'db', 'standard', VatTreatment::Standard),
                new InvoiceLineData(2, 'Books', '1', 20000, 500, 20000 * $sign, 1000 * $sign, 21000 * $sign, 'db', 'reduced_2', VatTreatment::Reduced),
            ],
            'vatSummary' => [
                new VatSummaryLine(2700, 'standard', 100000 * $sign, 27000 * $sign, 127000 * $sign),
                new VatSummaryLine(500, 'reduced_2', 20000 * $sign, 1000 * $sign, 21000 * $sign),
            ],
        ]);
    }

    /**
     * @return list<string>
     */
    private function texts(\DOMXPath $xpath, string $expression): array
    {
        $texts = [];
        $count = $this->xpathInt($xpath, 'count('.$expression.')');

        for ($position = 1; $position <= $count; $position++) {
            $texts[] = (string) $xpath->evaluate('string(('.$expression.')['.$position.'])');
        }

        return $texts;
    }

    private function builder(): InvoiceDataBuilder
    {
        return new InvoiceDataBuilder($this->app->make(InvoicingHuServiceProvider::PROFILE_BINDING));
    }
}

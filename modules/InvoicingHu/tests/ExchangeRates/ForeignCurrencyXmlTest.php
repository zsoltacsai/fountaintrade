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
use FountainTrade\InvoicingHu\Nav\Xml\NavAmounts;
use FountainTrade\InvoicingHu\Providers\InvoicingHuServiceProvider;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesForeignCurrency;
use FountainTrade\InvoicingHu\Tests\Concerns\ValidatesNavXml;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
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

    public function test_a_foreign_invoice_without_a_declared_rate_basis_is_refused_at_issuance_but_an_issued_one_still_builds(): void
    {
        [$tenantId] = $this->foreignTenant();
        $draft = $this->euroDraft($tenantId);

        $this->assertContains('exchange_rate_source:basis_not_declared', array_map(static fn ($violation): string => $violation->field.':'.$violation->code, $this->app->make(InvoicingHuServiceProvider::PROFILE_BINDING)->validate($draft)));
        $this->assertStringContainsString('<exchangeRate>366.200000</exchangeRate>', $this->builder()->build($draft, 'FT-2026/00013'));
    }

    public function test_the_forint_amounts_of_many_small_lines_add_up_exactly_to_the_rate_summaries_and_the_totals(): void
    {
        $lines = [];

        for ($id = 1; $id <= 9; $id++) {
            $standard = $id % 3 !== 0;
            $net = 5 + $id;
            $vat = $standard ? (int) round($net * 0.27) : (int) round($net * 0.05);
            $lines[] = new InvoiceLineData($id, 'Item '.$id, '1', $net, $standard ? 2700 : 500, $net, $vat, $net + $vat, 'db', $standard ? 'standard' : 'reduced_2', $standard ? VatTreatment::Standard : VatTreatment::Reduced);
        }

        $draft = $this->draft([
            'tenantId' => $this->tenant(),
            'currencyCode' => 'EUR',
            'exchangeRate' => new DocumentExchangeRate('366.200000', 'mnb', CarbonImmutable::parse('2026-12-14')),
            'netTotal' => array_sum(array_map(static fn (InvoiceLineData $line): int => $line->netTotal, $lines)),
            'vatTotal' => array_sum(array_map(static fn (InvoiceLineData $line): int => $line->vatTotal, $lines)),
            'grossTotal' => array_sum(array_map(static fn (InvoiceLineData $line): int => $line->grossTotal, $lines)),
            'lines' => $lines,
            'vatSummary' => VatSummaryLine::group($lines),
        ]);

        $xml = $this->builder()->build($draft, 'FT-2026/00020');
        $xpath = $this->xpath($xml);

        $this->assertValidInvoiceData($xml);
        $lineNet = array_sum(array_map('floatval', $this->texts($xpath, '//d:line//d:lineNetAmountHUF')));
        $lineVat = array_sum(array_map('floatval', $this->texts($xpath, '//d:line//d:lineVatAmountHUF')));
        $this->assertEqualsWithDelta($lineNet, array_sum(array_map('floatval', $this->texts($xpath, '//d:summaryByVatRate//d:vatRateNetAmountHUF'))), 0.001);
        $this->assertEqualsWithDelta($lineVat, array_sum(array_map('floatval', $this->texts($xpath, '//d:summaryByVatRate//d:vatRateVatAmountHUF'))), 0.001);
        $this->assertEqualsWithDelta($lineNet, (float) $xpath->evaluate('string(//d:summaryNormal/d:invoiceNetAmountHUF)'), 0.001);
        $this->assertEqualsWithDelta($lineVat, (float) $xpath->evaluate('string(//d:summaryNormal/d:invoiceVatAmountHUF)'), 0.001);
        $this->assertEqualsWithDelta($lineNet + $lineVat, (float) $xpath->evaluate('string(//d:summaryGrossData/d:invoiceGrossAmountHUF)'), 0.001);

        $expectedVat = 0;

        foreach (['standard', 'reduced_2'] as $code) {
            $expectedVat += (int) round(array_sum(array_map(static fn (InvoiceLineData $line): int => $line->vatRateCode === $code ? $line->vatTotal : 0, $lines)) * 3.662);
        }

        $this->assertEqualsWithDelta($expectedVat, $lineVat, 0.001);
    }

    public function test_the_fake_nav_accepts_consistent_forint_amounts_and_aborts_amounts_that_do_not_add_up(): void
    {
        $xml = $this->builder()->build($this->euroDraft($this->tenant()), 'FT-2026/00022');

        $this->assertSame([], FakeNavOnlineInvoice::forintAmountViolations($xml));
        $this->assertSame([], FakeNavOnlineInvoice::forintAmountViolations($this->builder()->build($this->draft(['tenantId' => $this->tenant()]), 'FT-2026/00023')));

        $lineTampered = str_replace('<lineNetAmountHUF>366200.00</lineNetAmountHUF>', '<lineNetAmountHUF>366201.00</lineNetAmountHUF>', $xml);
        $totalTampered = str_replace('<invoiceVatAmountHUF>102536.00</invoiceVatAmountHUF>', '<invoiceVatAmountHUF>102537.00</invoiceVatAmountHUF>', $xml);

        $this->assertNotSame($xml, $lineTampered);
        $this->assertNotSame($xml, $totalTampered);
        $this->assertNotSame([], FakeNavOnlineInvoice::forintAmountViolations($lineTampered));
        $this->assertNotSame([], FakeNavOnlineInvoice::forintAmountViolations($totalTampered));
    }

    public function test_a_non_forint_invoice_without_a_usable_rate_is_refused_and_never_gets_a_default_of_one(): void
    {
        $tenant = $this->tenant();
        $withoutRate = $this->euroDraft($tenant, overrides: ['exchangeRate' => null]);
        $zeroRate = $this->euroDraft($tenant, overrides: ['exchangeRate' => new DocumentExchangeRate('0.000000', 'mnb', CarbonImmutable::parse('2026-12-14'))]);

        foreach ([$withoutRate, $zeroRate] as $broken) {
            try {
                NavAmounts::for($broken, $broken->lines);
                $this->fail('A non-forint draft needs a usable rate.');
            } catch (InvoiceDataUnbuildable $unbuildable) {
                $this->assertContains($broken === $withoutRate ? 'exchange_rate: required' : 'exchange_rate: invalid', $unbuildable->problems);
            }
        }

        $this->expectException(InvoiceDataUnbuildable::class);
        $this->builder()->build($withoutRate, 'FT-2026/00021');
    }

    private function tenant(): int
    {
        [$tenantId] = $this->foreignTenant();
        $this->declareBasis($tenantId, 'mnb');

        return $tenantId;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function euroDraft(int $tenantId, InvoiceType $type = InvoiceType::Normal, array $overrides = []): DocumentDraft
    {
        $sign = $type === InvoiceType::Normal ? 1 : -1;

        return $this->draft([...[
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
        ], ...$overrides]);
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

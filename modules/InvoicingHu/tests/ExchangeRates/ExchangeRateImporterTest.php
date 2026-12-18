<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\ExchangeRates;

use Carbon\CarbonImmutable;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateImporter;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateImportFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class ExchangeRateImporterTest extends TestCase
{
    use RefreshDatabase;

    private const string ECB = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01" xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref">
	<gesmes:subject>Reference rates</gesmes:subject>
	<Cube>
		<Cube time='2026-12-17'>
			<Cube currency='USD' rate='1.0711'/>
			<Cube currency='JPY' rate='172.65'/>
			<Cube currency='HUF' rate='365.68'/>
		</Cube>
		<Cube time='2026-12-16'>
			<Cube currency='USD' rate='1.0690'/>
			<Cube currency='HUF' rate='367.1'/>
		</Cube>
	</Cube>
</gesmes:Envelope>
XML;

    private const string MNB = '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body><GetExchangeRatesResponse xmlns="http://www.mnb.hu/webservices/"><GetExchangeRatesResult>&lt;MNBExchangeRates&gt;&lt;Day date="2026-12-17"&gt;&lt;Rate unit="1" curr="EUR"&gt;366,2&lt;/Rate&gt;&lt;Rate unit="100" curr="JPY"&gt;211,26&lt;/Rate&gt;&lt;Rate unit="1" curr="USD"&gt;342,18&lt;/Rate&gt;&lt;/Day&gt;&lt;Day date="2026-12-16"&gt;&lt;Rate unit="1" curr="EUR"&gt;367,84&lt;/Rate&gt;&lt;/Day&gt;&lt;/MNBExchangeRates&gt;</GetExchangeRatesResult></GetExchangeRatesResponse></s:Body></s:Envelope>';

    public function test_the_ecb_feed_keeps_only_the_configured_currencies_and_the_forint(): void
    {
        $rows = ExchangeRateImporter::parseEcb(self::ECB, ['EUR', 'USD', 'HUF']);

        $this->assertCount(4, $rows);
        $this->assertContains(['currency' => 'USD', 'date' => '2026-12-17', 'rate' => '1.07110000'], $rows);
        $this->assertContains(['currency' => 'HUF', 'date' => '2026-12-16', 'rate' => '367.10000000'], $rows);
    }

    public function test_the_mnb_answer_uses_the_decimal_comma_and_normalises_the_unit(): void
    {
        $rows = ExchangeRateImporter::parseMnb(self::MNB, ['EUR', 'USD', 'JPY']);

        $this->assertCount(4, $rows);
        $this->assertContains(['currency' => 'EUR', 'date' => '2026-12-17', 'rate' => '366.20000000'], $rows);
        $this->assertContains(['currency' => 'JPY', 'date' => '2026-12-17', 'rate' => '2.11260000'], $rows);
    }

    public function test_the_import_stores_the_rates_idempotently_and_updates_a_corrected_value(): void
    {
        Http::fake([
            'ecb.test/*' => Http::response(self::ECB),
            'mnb.test/*' => Http::sequence()->push(self::MNB)->push(self::MNB)->push(str_replace('366,2', '366,5', self::MNB)),
        ]);
        config(['invoicing-hu.exchange_rates.ecb_url' => 'https://ecb.test/daily.xml', 'invoicing-hu.exchange_rates.mnb_url' => 'https://mnb.test/service', 'invoicing-hu.foreign_currencies' => ['EUR', 'USD']]);

        Artisan::call('ft:invoicing-hu:import-rates');
        $this->assertSame(0, Artisan::call('ft:invoicing-hu:import-rates'));

        $this->assertSame(3 + 4, DB::table('invoicinghu_exchange_rates')->count());
        $this->assertSame('366.20000000', DB::table('invoicinghu_exchange_rates')->where(['source' => 'mnb', 'currency' => 'EUR', 'rate_date' => '2026-12-17'])->value('rate'));
        $this->assertSame(0, DB::table('invoicinghu_exchange_rates')->where('currency', 'JPY')->count());

        $this->app->make(ExchangeRateImporter::class)->importMnb(CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-17'));
        $this->assertSame('366.50000000', DB::table('invoicinghu_exchange_rates')->where(['source' => 'mnb', 'currency' => 'EUR', 'rate_date' => '2026-12-17'])->value('rate'));
    }

    public function test_an_unreadable_or_failing_answer_stores_nothing_and_fails_the_command(): void
    {
        Http::fake(['mnb.test/*' => Http::response('not xml', 200), 'ecb.test/*' => Http::response('', 500)]);
        config(['invoicing-hu.exchange_rates.ecb_url' => 'https://ecb.test/daily.xml', 'invoicing-hu.exchange_rates.mnb_url' => 'https://mnb.test/service']);

        $this->assertSame(1, Artisan::call('ft:invoicing-hu:import-rates', ['source' => 'mnb']));
        $this->assertSame(1, Artisan::call('ft:invoicing-hu:import-rates', ['source' => 'ecb']));
        $this->assertSame(2, Artisan::call('ft:invoicing-hu:import-rates', ['source' => 'other']));
        $this->assertSame(0, DB::table('invoicinghu_exchange_rates')->count());

        $this->expectException(ExchangeRateImportFailed::class);
        ExchangeRateImporter::parseEcb('<broken', ['EUR']);
    }

    public function test_a_plain_http_source_is_refused_and_an_oversized_answer_is_dropped(): void
    {
        Http::fake(['unused.test/*' => Http::response(self::MNB)]);
        config(['invoicing-hu.exchange_rates.mnb_url' => 'http://mnb.test/service']);

        $this->assertNotSame(0, Artisan::call('ft:invoicing-hu:import-rates', ['source' => 'mnb']));
        Http::assertNothingSent();

        config(['invoicing-hu.exchange_rates.mnb_url' => 'https://mnb.test/service', 'invoicing-hu.exchange_rates.max_response_bytes' => 1024]);
        Http::fake(['mnb.test/*' => Http::response(str_repeat('x', 4096))]);

        $this->assertNotSame(0, Artisan::call('ft:invoicing-hu:import-rates', ['source' => 'mnb']));
        $this->assertSame(0, DB::table('invoicinghu_exchange_rates')->count());
    }

    public function test_rows_with_a_malformed_date_unit_or_non_positive_rate_are_dropped(): void
    {
        $bad = str_replace(['unit="1" curr="EUR"&gt;366,2', 'date="2026-12-16"'], ['unit="0" curr="EUR"&gt;366,2', 'date="16-12-2026"'], self::MNB);

        $rows = ExchangeRateImporter::parseMnb($bad, ['EUR', 'USD']);

        $this->assertSame([['currency' => 'USD', 'date' => '2026-12-17', 'rate' => '342.18000000']], $rows);
        $this->assertSame([['currency' => 'USD', 'date' => '2026-12-16', 'rate' => '1.06900000']], ExchangeRateImporter::parseEcb(str_replace("'1.0711'", "'0'", self::ECB), ['USD']));
    }
}

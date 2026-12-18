<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\ExchangeRates;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use SimpleXMLElement;

final readonly class ExchangeRateImporter
{
    private const string ECB_NAMESPACE = 'http://www.ecb.int/vocabulary/2002-08-01/eurofxref';

    private const string MNB_NAMESPACE = 'http://www.mnb.hu/webservices/';

    public function importEcb(bool $history): int
    {
        $url = (string) config($history ? 'invoicing-hu.exchange_rates.ecb_history_url' : 'invoicing-hu.exchange_rates.ecb_url');
        $rows = self::parseEcb($this->fetch($url, null), $this->ecbCurrencies());

        return $this->store(ExchangeRateBasis::Ecb, $rows);
    }

    public function importMnb(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $currencies = HungarianExchangeRateResolver::currencies();

        if ($currencies === []) {
            return 0;
        }

        $body = sprintf(
            '<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><GetExchangeRates xmlns="%s"><startDate>%s</startDate><endDate>%s</endDate><currencyNames>%s</currencyNames></GetExchangeRates></soap:Body></soap:Envelope>',
            self::MNB_NAMESPACE,
            $from->toDateString(),
            $to->toDateString(),
            implode(',', $currencies),
        );
        $rows = self::parseMnb($this->fetch((string) config('invoicing-hu.exchange_rates.mnb_url'), $body), $currencies);

        return $this->store(ExchangeRateBasis::Mnb, $rows);
    }

    /**
     * @param  list<string>  $currencies
     * @return list<array{currency: string, date: string, rate: string}>
     *
     * @throws ExchangeRateImportFailed
     */
    public static function parseEcb(string $xml, array $currencies): array
    {
        $document = self::load($xml);
        $document->registerXPathNamespace('e', self::ECB_NAMESPACE);
        $rows = [];

        foreach ($document->xpath('//e:Cube[@time]') ?: [] as $day) {
            $date = (string) $day['time'];

            foreach ($day->children(self::ECB_NAMESPACE) as $cube) {
                $attributes = $cube->attributes();
                $currency = (string) ($attributes['currency'] ?? '');
                $rate = (string) ($attributes['rate'] ?? '');

                if (in_array($currency, $currencies, true) && self::valid($date, $rate)) {
                    $rows[] = ['currency' => $currency, 'date' => $date, 'rate' => (string) BigDecimal::of($rate)->toScale(8, RoundingMode::HalfUp)];
                }
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $currencies
     * @return list<array{currency: string, date: string, rate: string}>
     *
     * @throws ExchangeRateImportFailed
     */
    public static function parseMnb(string $soap, array $currencies): array
    {
        $envelope = self::load($soap);
        $result = $envelope->xpath("//*[local-name()='GetExchangeRatesResult']") ?: [];
        $inner = $result === [] ? '' : (string) $result[0];
        $document = self::load($inner);
        $rows = [];

        foreach ($document->xpath('//Day[@date]') ?: [] as $day) {
            $date = (string) $day['date'];

            foreach ($day->Rate as $entry) {
                $currency = (string) $entry['curr'];
                $unit = (string) $entry['unit'];
                $value = str_replace(',', '.', trim((string) $entry));

                if (! in_array($currency, $currencies, true) || ! self::valid($date, $value) || preg_match('/^[1-9]\d{0,3}$/', $unit) !== 1) {
                    continue;
                }

                $rows[] = ['currency' => $currency, 'date' => $date, 'rate' => (string) BigDecimal::of($value)->dividedBy($unit, 8, RoundingMode::HalfUp)];
            }
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function ecbCurrencies(): array
    {
        return [...HungarianExchangeRateResolver::currencies(), HungarianExchangeRateResolver::TAX_CURRENCY];
    }

    private function fetch(string $url, ?string $soapBody): string
    {
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            throw ExchangeRateImportFailed::because('insecure_url');
        }

        $limit = max(1024, (int) config('invoicing-hu.exchange_rates.max_response_bytes', 4194304));

        try {
            $request = Http::timeout(15)->connectTimeout(5)->retry(2, 500, throw: false)->withOptions([
                'allow_redirects' => false,
                'on_headers' => static function (ResponseInterface $response) use ($limit): void {
                    if ((int) $response->getHeaderLine('Content-Length') > $limit) {
                        throw new RuntimeException('response_too_large');
                    }
                },
            ]);
            $response = $soapBody === null
                ? $request->get($url)
                : $request->withHeaders(['SOAPAction' => '"'.self::MNB_NAMESPACE.'MNBArfolyamServiceSoap/GetExchangeRates"'])->withBody($soapBody, 'text/xml; charset=utf-8')->post($url);
        } catch (ConnectionException|GuzzleException) {
            throw ExchangeRateImportFailed::because('connection');
        }

        if (! $response->successful()) {
            throw ExchangeRateImportFailed::because('http_'.$response->status());
        }

        $body = $response->body();

        if (strlen($body) > $limit) {
            throw ExchangeRateImportFailed::because('response_too_large');
        }

        return $body;
    }

    /**
     * @param  list<array{currency: string, date: string, rate: string}>  $rows
     */
    private function store(ExchangeRateBasis $basis, array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        $now = now();
        $records = array_map(static fn (array $row): array => [
            'source' => $basis->value,
            'currency' => $row['currency'],
            'rate_date' => $row['date'],
            'rate' => $row['rate'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows);

        foreach (array_chunk($records, 500) as $chunk) {
            DB::table('invoicinghu_exchange_rates')->upsert($chunk, ['source', 'currency', 'rate_date'], ['rate', 'updated_at']);
        }

        return count($records);
    }

    private static function valid(string $date, string $rate): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
            && preg_match('/^\d{1,8}(\.\d{1,8})?$/', $rate) === 1
            && BigDecimal::of($rate)->isGreaterThan(0);
    }

    /**
     * @throws ExchangeRateImportFailed
     */
    private static function load(string $xml): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($document === false) {
            throw ExchangeRateImportFailed::because('unreadable_response');
        }

        return $document;
    }
}

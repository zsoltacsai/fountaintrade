<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Fakes;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;

final class FakeNavOnlineInvoice
{
    public const string TEST_HOST = 'api-test.onlineszamla.nav.gov.hu';

    public const string PRODUCTION_HOST = 'api.onlineszamla.nav.gov.hu';

    public const string TOKEN = 'TKN0123456789ABCDEF';

    /**
     * @var list<array{host: string, path: string, operation: string, login: string, requestId: string, softwareId: string, body: string}>
     */
    public array $requests = [];

    public bool $unreachable = false;

    public ?string $forcedError = null;

    public int $forcedStatus = 200;

    public ?string $forcedBody = null;

    public ?Closure $beforeResponse = null;

    /**
     * @var array<string, array{requestId: string, insDate: int, items: list<array{index: int, operation: string, content: string}>}>
     */
    public array $transactions = [];

    /**
     * @var list<array{status: string, messages: list<array{level: string, code: string, tag: string, line: int}>}>
     */
    public array $statusScript = [];

    public bool $loseResponseAfterProcessing = false;

    public bool $loseRequest = false;

    public int $listPageSize = 100;

    private int $sequence = 0;

    private bool $scriptConsumed = false;

    /**
     * @param  array<string, array{password: string, signing_key: string, exchange_key: string, tax_number: string}>  $accounts
     */
    public function __construct(private readonly array $accounts) {}

    /**
     * @param  array<string, array{password: string, signing_key: string, exchange_key: string, tax_number: string}>  $accounts
     */
    public static function register(array $accounts): self
    {
        $fake = new self($accounts);

        Http::fake([
            self::TEST_HOST.'/*' => $fake->respond(...),
            self::PRODUCTION_HOST.'/*' => $fake->respond(...),
        ]);

        return $fake;
    }

    public function respond(Request $request): mixed
    {
        if ($this->unreachable) {
            throw new ConnectionException('connection refused');
        }

        $document = simplexml_load_string($request->body());
        $login = $document === false ? '' : $this->first($document, 'login');
        $softwareId = $document === false ? '' : $this->first($document, 'softwareId');
        $requestId = $document === false ? '' : $this->first($document, 'requestId');
        $operation = basename((string) parse_url($request->url(), PHP_URL_PATH));
        $this->requests[] = [
            'host' => (string) parse_url($request->url(), PHP_URL_HOST),
            'path' => (string) parse_url($request->url(), PHP_URL_PATH),
            'operation' => $operation,
            'login' => $login,
            'requestId' => $requestId,
            'softwareId' => $softwareId,
            'body' => $request->body(),
        ];

        if ($this->beforeResponse !== null) {
            ($this->beforeResponse)();
        }

        if ($this->forcedBody !== null) {
            return Http::response($this->forcedBody, $this->forcedStatus, ['Content-Type' => 'application/xml']);
        }

        if ($this->forcedError !== null) {
            return $this->error($this->forcedError, $this->forcedStatus);
        }

        if ($document === false) {
            return $this->error('INVALID_REQUEST', 400);
        }

        return $this->authenticated($document, $operation, $requestId);
    }

    private function authenticated(SimpleXMLElement $document, string $operation, string $requestId): mixed
    {
        $account = $this->accounts[$this->first($document, 'login')] ?? null;

        if ($account === null || strtoupper(hash('sha512', $account['password'])) !== $this->first($document, 'passwordHash')) {
            return $this->error('INVALID_SECURITY_USER', 401);
        }

        $timestamp = $this->first($document, 'timestamp');
        $compact = preg_replace('/[-:T]/', '', substr($timestamp, 0, 19));
        $invoiceHashes = '';

        foreach ($document->xpath('//*[local-name()="invoiceOperation"][*[local-name()="invoiceData"]]') ?: [] as $item) {
            $invoiceHashes .= strtoupper(hash('sha3-512', $this->childText($item, 'invoiceOperation').$this->childText($item, 'invoiceData')));
        }

        $expected = strtoupper(hash('sha3-512', $requestId.$compact.$account['signing_key'].$invoiceHashes));

        if ($expected !== $this->first($document, 'requestSignature')) {
            return $this->error('INVALID_REQUEST_SIGNATURE', 401);
        }

        if ($this->first($document, 'taxNumber') !== $account['tax_number'] || preg_match('/^[0-9A-Z\-]{18}$/D', $this->first($document, 'softwareId')) !== 1) {
            return $this->error('INVALID_REQUEST', 400);
        }

        return match ($operation) {
            'tokenExchange' => $this->tokenResponse($account['exchange_key'], $requestId),
            'queryTaxpayer' => $this->taxpayerResponse($requestId),
            'manageInvoice' => $this->manageInvoiceResponse($document, $requestId),
            'queryTransactionStatus' => $this->statusResponse($document, $requestId),
            'queryTransactionList' => $this->listResponse($document, $requestId),
            'queryInvoiceCheck' => $this->checkResponse($document, $requestId),
            default => $this->error('INVALID_REQUEST', 400),
        };
    }

    private function tokenResponse(string $exchangeKey, string $requestId): mixed
    {
        $encoded = base64_encode((string) openssl_encrypt(self::TOKEN, 'aes-128-ecb', $exchangeKey, OPENSSL_RAW_DATA));

        return $this->ok('TokenExchangeResponse', $requestId, '<encodedExchangeToken>'.$encoded.'</encodedExchangeToken><tokenValidityFrom>2026-12-16T10:00:00.000Z</tokenValidityFrom><tokenValidityTo>2026-12-16T10:05:00.000Z</tokenValidityTo>');
    }

    private function taxpayerResponse(string $requestId): mixed
    {
        return $this->ok('QueryTaxpayerResponse', $requestId, '<infoDate>2026-12-16T10:00:00.000Z</infoDate><taxpayerValidity>true</taxpayerValidity><taxpayerData><taxpayerName>Minta Kereskedelmi Kft.</taxpayerName><taxNumberDetail><taxpayerId>12345678</taxpayerId></taxNumberDetail></taxpayerData>');
    }

    private function manageInvoiceResponse(SimpleXMLElement $document, string $requestId): mixed
    {
        if ($this->first($document, 'exchangeToken') !== self::TOKEN) {
            return $this->error('INVALID_EXCHANGE_TOKEN', 400);
        }

        if ($this->loseRequest) {
            throw new ConnectionException('operation timed out');
        }

        $items = [];

        foreach ($document->xpath('//*[local-name()="invoiceOperation"][*[local-name()="invoiceData"]]') ?: [] as $item) {
            $items[] = [
                'index' => (int) $this->childText($item, 'index'),
                'operation' => $this->childText($item, 'invoiceOperation'),
                'content' => (string) base64_decode($this->childText($item, 'invoiceData'), true),
            ];
        }

        $transactionId = 'TRX'.str_pad((string) ++$this->sequence, 6, '0', STR_PAD_LEFT);
        $this->transactions[$transactionId] = ['requestId' => $requestId, 'insDate' => now()->getTimestamp(), 'items' => $items];

        if ($this->loseResponseAfterProcessing) {
            throw new ConnectionException('operation timed out');
        }

        return $this->ok('ManageInvoiceResponse', $requestId, '<transactionId>'.$transactionId.'</transactionId>');
    }

    private function statusResponse(SimpleXMLElement $document, string $requestId): mixed
    {
        $transactionId = $this->first($document, 'transactionId');
        $transaction = $this->transactions[$transactionId] ?? null;

        if ($transaction === null) {
            return $this->error('INVALID_REQUEST', 400);
        }

        $this->scriptConsumed = $this->statusScript !== [];
        $script = array_shift($this->statusScript) ?? ['status' => 'DONE', 'messages' => []];
        $withOriginal = $this->first($document, 'returnOriginalRequest') === 'true';
        $results = '';

        foreach ($transaction['items'] as $item) {
            $messages = '';
            $violations = $this->scriptConsumed ? [] : [...$this->measuredRuleViolations($transactionId, $item), ...self::forintAmountViolations($item['content'])];

            foreach ($violations as $violation) {
                $messages .= '<businessValidationMessages><validationResultCode>ERROR</validationResultCode><validationErrorCode>'.$violation['code'].'</validationErrorCode><message>'.$violation['message'].'</message><pointer><tag>'.$violation['tag'].'</tag></pointer></businessValidationMessages>';
            }

            foreach ($script['messages'] as $message) {
                $messages .= '<businessValidationMessages><validationResultCode>'.$message['level'].'</validationResultCode><validationErrorCode>'.$message['code'].'</validationErrorCode><message>Buyer Kiss Anna, Titkos utca 9. rejected</message><pointer><tag>'.$message['tag'].'</tag><value>Kiss Anna</value><line>'.$message['line'].'</line></pointer></businessValidationMessages>';
            }

            $results .= '<processingResult><index>'.$item['index'].'</index><invoiceStatus>'.($violations === [] ? $script['status'] : 'ABORTED').'</invoiceStatus>'.$messages.'<compressedContentIndicator>false</compressedContentIndicator>'
                .($withOriginal ? '<originalRequest>'.base64_encode($item['content']).'</originalRequest>' : '').'</processingResult>';
        }

        return $this->ok('QueryTransactionStatusResponse', $requestId, '<processingResults>'.$results.'<originalRequestVersion>3.0</originalRequestVersion></processingResults>');
    }

    /**
     * Internal consistency guard of the fake, not a measured NAV rule: the forint amounts of the lines, the VAT rate summaries and the invoice totals must add up exactly.
     *
     * @return list<array{code: string, tag: string, message: string}>
     */
    public static function forintAmountViolations(string $content): array
    {
        $document = simplexml_load_string($content);

        if ($document === false) {
            return [];
        }

        $violations = [];
        $mismatch = static function (string $tag, string $message) use (&$violations): void {
            $violations[] = ['code' => 'FAKE_FORINT_AMOUNTS_DO_NOT_ADD_UP', 'tag' => $tag, 'message' => $message];
        };
        $value = static fn (SimpleXMLElement $node, string $path): string => trim((string) (($node->xpath($path) ?: [null])[0] ?? '0'));
        $equal = static fn (string $left, string $right): bool => abs((float) $left - (float) $right) < 0.005;
        $lineSums = [];
        $netSum = 0.0;
        $vatSum = 0.0;

        foreach ($document->xpath('//*[local-name()="invoiceLines"]/*[local-name()="line"]') ?: [] as $line) {
            $net = $value($line, './/*[local-name()="lineNetAmountHUF"]');
            $vat = $value($line, './/*[local-name()="lineVatAmountHUF"]');
            $gross = $value($line, './/*[local-name()="lineGrossAmountNormalHUF"]');
            $rate = $value($line, './/*[local-name()="lineVatRate"]/*[local-name()="vatPercentage"]').'|'.count($line->xpath('.//*[local-name()="lineVatRate"]/*[local-name()="vatExemption"]') ?: []);

            if (! $equal((string) ((float) $net + (float) $vat), $gross)) {
                $mismatch('InvoiceData/invoiceMain/invoice/invoiceLines/line/lineAmountsNormal/lineGrossAmountData/lineGrossAmountNormalHUF', 'The gross forint amount of a line is not its net plus VAT.');
            }

            $lineSums[$rate] = [(($lineSums[$rate][0] ?? 0.0) + (float) $net), (($lineSums[$rate][1] ?? 0.0) + (float) $vat)];
            $netSum += (float) $net;
            $vatSum += (float) $vat;
        }

        foreach ($document->xpath('//*[local-name()="summaryByVatRate"]') ?: [] as $summary) {
            $rate = $value($summary, './/*[local-name()="vatRate"]/*[local-name()="vatPercentage"]').'|'.count($summary->xpath('.//*[local-name()="vatRate"]/*[local-name()="vatExemption"]') ?: []);
            $net = $value($summary, './/*[local-name()="vatRateNetAmountHUF"]');
            $vat = $value($summary, './/*[local-name()="vatRateVatAmountHUF"]');

            if (! $equal((string) ($lineSums[$rate][0] ?? 0.0), $net) || ! $equal((string) ($lineSums[$rate][1] ?? 0.0), $vat)) {
                $mismatch('InvoiceData/invoiceMain/invoice/invoiceSummary/summaryNormal/summaryByVatRate', 'The forint amounts of the lines do not add up to the VAT rate summary.');
            }

            if (! $equal((string) ((float) $net + (float) $vat), $value($summary, './/*[local-name()="vatRateGrossAmountHUF"]'))) {
                $mismatch('InvoiceData/invoiceMain/invoice/invoiceSummary/summaryNormal/summaryByVatRate/vatRateGrossData/vatRateGrossAmountHUF', 'The gross forint amount of a VAT rate is not its net plus VAT.');
            }
        }

        $invoiceNet = $value($document, '//*[local-name()="invoiceNetAmountHUF"]');
        $invoiceVat = $value($document, '//*[local-name()="invoiceVatAmountHUF"]');

        if (! $equal((string) $netSum, $invoiceNet) || ! $equal((string) $vatSum, $invoiceVat)) {
            $mismatch('InvoiceData/invoiceMain/invoice/invoiceSummary/summaryNormal/invoiceNetAmountHUF', 'The forint amounts of the lines do not add up to the invoice totals.');
        }

        if (! $equal((string) ((float) $invoiceNet + (float) $invoiceVat), $value($document, '//*[local-name()="invoiceGrossAmountHUF"]'))) {
            $mismatch('InvoiceData/invoiceMain/invoice/invoiceSummary/summaryGrossData/invoiceGrossAmountHUF', 'The gross forint total is not the net plus VAT.');
        }

        return $violations;
    }

    /**
     * @param  array{index: int, operation: string, content: string}  $item
     * @return list<array{code: string, tag: string, message: string}>
     */
    private function measuredRuleViolations(string $transactionId, array $item): array
    {
        if (! in_array($item['operation'], ['MODIFY', 'STORNO'], true)) {
            return [];
        }

        $document = simplexml_load_string($item['content']);

        if ($document === false) {
            return [];
        }

        $violations = [];
        $numbers = [];
        $references = [];

        foreach ($document->xpath('//*[local-name()="line"]') ?: [] as $line) {
            $numbers[] = (int) $this->childText($line, 'lineNumber');

            foreach ($line->xpath('./*[local-name()="lineModificationReference"]/*[local-name()="lineNumberReference"]') ?: [] as $reference) {
                $references[] = (int) trim((string) $reference);
            }

            foreach ($line->xpath('./*[local-name()="lineModificationReference"]/*[local-name()="lineOperation"]') ?: [] as $operation) {
                if (trim((string) $operation) !== 'CREATE') {
                    $violations[] = ['code' => 'INVALID_LINE_OPERATION', 'tag' => 'InvoiceData/invoiceMain/invoice/invoiceLines/line/lineModificationReference/lineOperation', 'message' => 'Módosító vagy érvénytelenítő számláról beküldött adatszolgáltatásban a lineOperation elem értéknek minden esetben „CREATE”-nek kell lennie.'];
                }
            }
        }

        if ($numbers !== [] && $numbers !== range(1, count($numbers))) {
            $violations[] = ['code' => 'LINE_NUMBER_NOT_SEQUENTIAL', 'tag' => 'InvoiceData/invoiceMain/invoice/invoiceLines/line/lineNumber', 'message' => 'A számla tételeinek sorszámozása nem monoton növekvő.'];
        }

        $used = $this->chainNumbers($this->first($document, 'originalInvoiceNumber'), $transactionId);

        foreach ($references as $reference) {
            if (in_array($reference, $used, true)) {
                $violations[] = ['code' => 'INVOICE_LINE_ALREADY_EXISTS', 'tag' => 'InvoiceData/invoiceMain/invoice/invoiceLines/line/lineModificationReference/lineNumberReference', 'message' => 'A megadott sorszámmal már létezik tétel a számlaláncban.'];
            }
        }

        return $violations;
    }

    /**
     * @return list<int>
     */
    private function chainNumbers(string $original, string $before): array
    {
        $used = [];

        foreach ($this->transactions as $id => $transaction) {
            if ($id === $before) {
                break;
            }

            foreach ($transaction['items'] as $item) {
                $document = simplexml_load_string($item['content']);

                if ($document === false) {
                    continue;
                }

                if ($item['operation'] === 'CREATE' && $this->first($document, 'invoiceNumber') === $original) {
                    $count = count($document->xpath('//*[local-name()="line"]') ?: []);
                    $used = [...$used, ...($count > 0 ? range(1, $count) : [])];

                    continue;
                }

                if (in_array($item['operation'], ['MODIFY', 'STORNO'], true) && $this->first($document, 'originalInvoiceNumber') === $original && $this->measuredRuleViolations($id, $item) === []) {
                    foreach ($document->xpath('//*[local-name()="lineNumberReference"]') ?: [] as $reference) {
                        $used[] = (int) trim((string) $reference);
                    }
                }
            }
        }

        return $used;
    }

    private function listResponse(SimpleXMLElement $document, string $requestId): mixed
    {
        $from = strtotime($this->first($document, 'dateTimeFrom'));
        $to = strtotime($this->first($document, 'dateTimeTo'));
        $page = max(1, (int) $this->first($document, 'page'));
        $inRange = [];

        foreach ($this->transactions as $id => $transaction) {
            if ($transaction['insDate'] >= $from && $transaction['insDate'] <= $to) {
                $inRange[$id] = $transaction;
            }
        }

        $pages = max(1, (int) ceil(count($inRange) / $this->listPageSize));
        $slice = array_slice($inRange, ($page - 1) * $this->listPageSize, $this->listPageSize, true);
        $rows = '';

        foreach ($slice as $id => $transaction) {
            $rows .= '<transaction><insDate>'.gmdate('Y-m-d\TH:i:s', $transaction['insDate']).'.000Z</insDate><insCusUser>techuser</insCusUser><source>MGM</source><transactionId>'.$id.'</transactionId><requestStatus>FINISHED</requestStatus><technicalAnnulment>false</technicalAnnulment><originalRequestVersion>3.0</originalRequestVersion><itemCount>'.count($transaction['items']).'</itemCount></transaction>';
        }

        return $this->ok('QueryTransactionListResponse', $requestId, '<transactionListResult><currentPage>'.$page.'</currentPage><availablePage>'.$pages.'</availablePage>'.$rows.'</transactionListResult>');
    }

    private function checkResponse(SimpleXMLElement $document, string $requestId): mixed
    {
        $number = $this->first($document, 'invoiceNumber');
        $exists = false;

        foreach ($this->transactions as $transaction) {
            foreach ($transaction['items'] as $item) {
                $exists = $exists || str_contains($item['content'], '<invoiceNumber>'.$number.'</invoiceNumber>');
            }
        }

        return $this->ok('QueryInvoiceCheckResponse', $requestId, '<invoiceCheckResult>'.($exists ? 'true' : 'false').'</invoiceCheckResult>');
    }

    private function childText(SimpleXMLElement $node, string $name): string
    {
        $nodes = $node->xpath('./*[local-name()="'.$name.'"]');

        return is_array($nodes) && $nodes !== [] ? trim((string) $nodes[0]) : '';
    }

    private function ok(string $root, string $requestId, string $payload): mixed
    {
        $body = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<'.$root.' xmlns="http://schemas.nav.gov.hu/OSA/3.0/api" xmlns:common="http://schemas.nav.gov.hu/NTCA/1.0/common">'
            .'<common:header><common:requestId>'.$requestId.'</common:requestId><common:timestamp>2026-12-16T10:00:00.000Z</common:timestamp><common:requestVersion>3.0</common:requestVersion><common:headerVersion>1.0</common:headerVersion></common:header>'
            .'<common:result><common:funcCode>OK</common:funcCode></common:result>'
            .$payload
            .'</'.$root.'>';

        return Http::response($body, 200, ['Content-Type' => 'application/xml']);
    }

    private function error(string $code, int $status): mixed
    {
        $body = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<GeneralErrorResponse xmlns="http://schemas.nav.gov.hu/OSA/3.0/api" xmlns:common="http://schemas.nav.gov.hu/NTCA/1.0/common">'
            .'<common:header><common:requestId>x</common:requestId></common:header>'
            .'<common:result><common:funcCode>ERROR</common:funcCode><common:errorCode>'.$code.'</common:errorCode><common:message>fake NAV message</common:message></common:result>'
            .'</GeneralErrorResponse>';

        return Http::response($body, $status, ['Content-Type' => 'application/xml']);
    }

    private function first(SimpleXMLElement $document, string $name): string
    {
        $nodes = $document->xpath('//*[local-name()="'.$name.'"]');

        return is_array($nodes) && $nodes !== [] ? trim((string) $nodes[0]) : '';
    }
}

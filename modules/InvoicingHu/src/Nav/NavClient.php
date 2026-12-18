<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;
use Throwable;
use XMLWriter;

final readonly class NavClient
{
    public const int BASE_TIMEOUT_SECONDS = 15;

    public const int MAX_TIMEOUT_SECONDS = 60;

    public const int EXTRA_SECONDS_PER_MEBIBYTE = 2;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    public const int MAX_INVOICE_DATA_RESPONSE_BYTES = 25165824;

    public const int MAX_INVOICE_DATA_BYTES = 33554432;

    private const int MAX_RESPONSE_BYTES = 1048576;

    public function __construct(private NavSoftware $software, private NavThrottle $throttle, private NavCallStats $stats) {}

    public static function timeoutFor(int $requestBytes): int
    {
        $extra = intdiv(max(0, $requestBytes), 1048576) * self::EXTRA_SECONDS_PER_MEBIBYTE;

        return min(self::MAX_TIMEOUT_SECONDS, self::BASE_TIMEOUT_SECONDS + $extra);
    }

    public function tokenExchange(NavEnvironment $environment, NavTechnicalUserCredentials $credentials): NavTokenResult
    {
        $requestId = NavRequestSigner::requestId();

        if (! $credentials->configured()) {
            return new NavTokenResult($this->missing($requestId));
        }

        [$call, $document] = $this->send($environment, 'tokenExchange', 'TokenExchangeRequest', $credentials, $requestId);

        if (! $call->succeeded() || $document === null) {
            return new NavTokenResult($call);
        }

        $token = $this->decryptToken($document, (string) $credentials->secret('exchange_key'));

        if ($token === null) {
            return new NavTokenResult(new NavCallResult(NavCallOutcome::Rejected, $requestId, 'INVALID_EXCHANGE_TOKEN', $call->httpStatus));
        }

        return new NavTokenResult($call, new NavExchangeToken($token));
    }

    public function queryTaxpayer(NavEnvironment $environment, NavTechnicalUserCredentials $credentials, string $taxNumber): NavTaxpayerResult
    {
        $requestId = NavRequestSigner::requestId();

        if (! $credentials->configured()) {
            return new NavTaxpayerResult($this->missing($requestId));
        }

        [$call, $document] = $this->send(
            $environment,
            'queryTaxpayer',
            'QueryTaxpayerRequest',
            $credentials,
            $requestId,
            static function (XMLWriter $writer) use ($taxNumber): void {
                $writer->writeElement('taxNumber', $taxNumber);
            },
        );

        if (! $call->succeeded() || $document === null) {
            return new NavTaxpayerResult($call);
        }

        $validity = $this->first($document, 'taxpayerValidity');
        $name = $this->first($document, 'taxpayerName');

        return new NavTaxpayerResult(
            $call,
            $validity === null ? null : $validity === 'true',
            $name === null || $name === '' ? null : $name,
        );
    }

    /**
     * @param  list<NavInvoiceOperation>  $operations
     */
    public function manageInvoice(
        NavEnvironment $environment,
        NavTechnicalUserCredentials $credentials,
        NavExchangeToken $token,
        array $operations,
        string $requestId,
    ): NavTransactionResult {
        if (! $credentials->configured()) {
            return new NavTransactionResult($this->missing($requestId));
        }

        $signed = array_map(static fn (NavInvoiceOperation $operation): array => ['operation' => $operation->operation, 'content' => $operation->encoded()], $operations);

        [$call, $document] = $this->send(
            $environment,
            'manageInvoice',
            'ManageInvoiceRequest',
            $credentials,
            $requestId,
            static function (XMLWriter $writer) use ($token, $operations): void {
                $writer->writeElement('exchangeToken', $token->value());
                $writer->startElement('invoiceOperations');
                $writer->writeElement('compressedContent', 'false');

                foreach ($operations as $position => $operation) {
                    $writer->startElement('invoiceOperation');
                    $writer->writeElement('index', (string) ($position + 1));
                    $writer->writeElement('invoiceOperation', $operation->operation);
                    $writer->writeElement('invoiceData', $operation->encoded());

                    if ($operation->electronicInvoiceHash !== null) {
                        $writer->startElement('electronicInvoiceHash');
                        $writer->writeAttribute('cryptoType', 'SHA3-512');
                        $writer->text($operation->electronicInvoiceHash);
                        $writer->endElement();
                    }

                    $writer->endElement();
                }

                $writer->endElement();
            },
            $signed,
        );

        if (! $call->succeeded() || $document === null) {
            return new NavTransactionResult($call);
        }

        $transactionId = $this->first($document, 'transactionId');

        if ($transactionId === null || preg_match('/^[+a-zA-Z0-9_]{1,30}$/D', $transactionId) !== 1) {
            return new NavTransactionResult(new NavCallResult(NavCallOutcome::Rejected, $requestId, 'INVALID_TRANSACTION_ID', $call->httpStatus));
        }

        return new NavTransactionResult($call, $transactionId);
    }

    public function queryTransactionStatus(
        NavEnvironment $environment,
        NavTechnicalUserCredentials $credentials,
        string $transactionId,
        bool $returnOriginalRequest = false,
    ): NavStatusResult {
        $requestId = NavRequestSigner::requestId();

        if (! $credentials->configured()) {
            return new NavStatusResult($this->missing($requestId));
        }

        [$call, $document] = $this->send(
            $environment,
            'queryTransactionStatus',
            'QueryTransactionStatusRequest',
            $credentials,
            $requestId,
            static function (XMLWriter $writer) use ($transactionId, $returnOriginalRequest): void {
                $writer->writeElement('transactionId', $transactionId);

                if ($returnOriginalRequest) {
                    $writer->writeElement('returnOriginalRequest', 'true');
                }
            },
        );

        if (! $call->succeeded() || $document === null) {
            return new NavStatusResult($call);
        }

        return new NavStatusResult($call, $this->processingResults($document));
    }

    public function queryTransactionList(
        NavEnvironment $environment,
        NavTechnicalUserCredentials $credentials,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $page = 1,
    ): NavTransactionListResult {
        $requestId = NavRequestSigner::requestId();

        if (! $credentials->configured()) {
            return new NavTransactionListResult($this->missing($requestId));
        }

        [$call, $document] = $this->send(
            $environment,
            'queryTransactionList',
            'QueryTransactionListRequest',
            $credentials,
            $requestId,
            static function (XMLWriter $writer) use ($from, $to, $page): void {
                $writer->writeElement('page', (string) max(1, $page));
                $writer->startElement('insDate');
                $writer->writeElement('dateTimeFrom', NavRequestSigner::headerTimestamp($from));
                $writer->writeElement('dateTimeTo', NavRequestSigner::headerTimestamp($to));
                $writer->endElement();
            },
        );

        if (! $call->succeeded() || $document === null) {
            return new NavTransactionListResult($call);
        }

        $transactions = [];

        foreach ($document->xpath('//*[local-name()="transaction"]') ?: [] as $node) {
            $id = $this->child($node, 'transactionId');

            if ($id === null || preg_match('/^[+a-zA-Z0-9_]{1,30}$/D', $id) !== 1) {
                continue;
            }

            $transactions[] = new NavListedTransaction($id, (string) $this->child($node, 'requestStatus'), $this->integer($this->child($node, 'itemCount')));
        }

        return new NavTransactionListResult(
            $call,
            $transactions,
            max(1, $this->integer($this->first($document, 'currentPage'))),
            max(1, $this->integer($this->first($document, 'availablePage'))),
        );
    }

    public function queryInvoiceCheck(NavEnvironment $environment, NavTechnicalUserCredentials $credentials, string $invoiceNumber): NavInvoiceCheckResult
    {
        $requestId = NavRequestSigner::requestId();

        if (! $credentials->configured()) {
            return new NavInvoiceCheckResult($this->missing($requestId));
        }

        [$call, $document] = $this->send(
            $environment,
            'queryInvoiceCheck',
            'QueryInvoiceCheckRequest',
            $credentials,
            $requestId,
            static function (XMLWriter $writer) use ($invoiceNumber): void {
                $writer->startElement('invoiceNumberQuery');
                $writer->writeElement('invoiceNumber', $invoiceNumber);
                $writer->writeElement('invoiceDirection', 'OUTBOUND');
                $writer->endElement();
            },
        );

        if (! $call->succeeded() || $document === null) {
            return new NavInvoiceCheckResult($call);
        }

        $result = $this->first($document, 'invoiceCheckResult');

        return new NavInvoiceCheckResult($call, $result === null ? null : $result === 'true');
    }

    public function queryInvoiceDigest(
        NavEnvironment $environment,
        NavTechnicalUserCredentials $credentials,
        DateTimeImmutable $issuedFrom,
        DateTimeImmutable $issuedTo,
        int $page = 1,
    ): NavInvoiceDigestResult {
        $requestId = NavRequestSigner::requestId();

        if (! $credentials->configured()) {
            return new NavInvoiceDigestResult($this->missing($requestId));
        }

        [$call, $document] = $this->send(
            $environment,
            'queryInvoiceDigest',
            'QueryInvoiceDigestRequest',
            $credentials,
            $requestId,
            static function (XMLWriter $writer) use ($issuedFrom, $issuedTo, $page): void {
                $writer->writeElement('page', (string) max(1, $page));
                $writer->writeElement('invoiceDirection', 'INBOUND');
                $writer->startElement('invoiceQueryParams');
                $writer->startElement('mandatoryQueryParams');
                $writer->startElement('invoiceIssueDate');
                $writer->writeElement('dateFrom', $issuedFrom->format('Y-m-d'));
                $writer->writeElement('dateTo', $issuedTo->format('Y-m-d'));
                $writer->endElement();
                $writer->endElement();
                $writer->endElement();
            },
        );

        if (! $call->succeeded() || $document === null) {
            return new NavInvoiceDigestResult($call);
        }

        $digests = [];

        foreach ($document->xpath('//*[local-name()="invoiceDigest"]') ?: [] as $node) {
            $digest = $this->digest($node);

            if ($digest !== null) {
                $digests[] = $digest;
            }
        }

        return new NavInvoiceDigestResult(
            $call,
            $digests,
            max(1, $this->integer($this->first($document, 'currentPage'))),
            max(1, $this->integer($this->first($document, 'availablePage'))),
        );
    }

    public function queryInvoiceData(
        NavEnvironment $environment,
        NavTechnicalUserCredentials $credentials,
        string $invoiceNumber,
        ?string $supplierTaxNumber = null,
    ): NavInvoiceDataResult {
        $requestId = NavRequestSigner::requestId();

        if (! $credentials->configured()) {
            return new NavInvoiceDataResult($this->missing($requestId));
        }

        [$call, $document] = $this->send(
            $environment,
            'queryInvoiceData',
            'QueryInvoiceDataRequest',
            $credentials,
            $requestId,
            static function (XMLWriter $writer) use ($invoiceNumber, $supplierTaxNumber): void {
                $writer->startElement('invoiceNumberQuery');
                $writer->writeElement('invoiceNumber', $invoiceNumber);
                $writer->writeElement('invoiceDirection', 'INBOUND');

                if ($supplierTaxNumber !== null) {
                    $writer->writeElement('supplierTaxNumber', $supplierTaxNumber);
                }

                $writer->endElement();
            },
            [],
            self::MAX_INVOICE_DATA_RESPONSE_BYTES,
        );

        if (! $call->succeeded() || $document === null) {
            return new NavInvoiceDataResult($call);
        }

        $encoded = $this->first($document, 'invoiceData');
        $xml = $encoded === null || $encoded === '' ? null : $this->decodeInvoiceData($encoded, $this->first($document, 'compressedContentIndicator') === 'true');

        if ($xml === null) {
            return new NavInvoiceDataResult(new NavCallResult(NavCallOutcome::Rejected, $requestId, 'INVALID_INVOICE_DATA', $call->httpStatus));
        }

        return new NavInvoiceDataResult($call, $xml);
    }

    private function digest(SimpleXMLElement $node): ?NavInvoiceDigest
    {
        $number = $this->child($node, 'invoiceNumber');
        $supplier = $this->child($node, 'supplierTaxNumber');
        $issued = $this->child($node, 'invoiceIssueDate');

        if (
            $number === null || $number === '' || mb_strlen($number) > 50
            || $supplier === null || preg_match('/^[0-9]{8}(?:-[0-9]-[0-9]{2})?$/D', $supplier) !== 1
            || $issued === null || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $issued) !== 1
        ) {
            return null;
        }

        $transactionId = $this->child($node, 'transactionId');
        $original = $this->child($node, 'originalInvoiceNumber');
        $modification = $this->child($node, 'modificationIndex');
        $inserted = $this->child($node, 'insDate');
        $payment = $this->child($node, 'paymentDate');
        $delivery = $this->child($node, 'invoiceDeliveryDate');
        $currency = $this->child($node, 'currency');

        return new NavInvoiceDigest(
            $number,
            substr($supplier, 0, 8),
            $this->text($this->child($node, 'supplierName'), 512),
            $this->text($this->child($node, 'customerTaxNumber'), 16),
            $this->text($this->child($node, 'customerName'), 512),
            $issued,
            $delivery !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $delivery) === 1 ? $delivery : null,
            $payment !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $payment) === 1 ? $payment : null,
            $this->text($this->child($node, 'paymentMethod'), 32),
            $currency !== null && preg_match('/^[A-Z]{3}$/D', $currency) === 1 ? $currency : 'HUF',
            $this->text($this->child($node, 'invoiceCategory'), 16) ?? 'NORMAL',
            $this->text($this->child($node, 'invoiceOperation'), 16) ?? 'CREATE',
            $this->amount($this->child($node, 'invoiceNetAmountHUF') ?? $this->child($node, 'invoiceNetAmount')),
            $this->amount($this->child($node, 'invoiceVatAmountHUF') ?? $this->child($node, 'invoiceVatAmount')),
            $transactionId !== null && preg_match('/^[+a-zA-Z0-9_]{1,30}$/D', $transactionId) === 1 ? $transactionId : null,
            $original !== null && $original !== '' && mb_strlen($original) <= 50 ? $original : null,
            $modification !== null && ctype_digit($modification) ? (int) $modification : null,
            $inserted !== null && $inserted !== '' && strtotime($inserted) !== false ? gmdate('Y-m-d H:i:s', (int) strtotime($inserted)) : null,
        );
    }

    private function amount(?string $value): ?string
    {
        return $value !== null && preg_match('/^-?\d{1,15}(?:\.\d{1,6})?$/D', $value) === 1 ? $value : null;
    }

    private function text(?string $value, int $limit): ?string
    {
        return $value === null || $value === '' ? null : mb_substr($value, 0, $limit);
    }

    private function decodeInvoiceData(string $encoded, bool $compressed): ?string
    {
        $decoded = base64_decode($encoded, true);

        if (! is_string($decoded) || $decoded === '') {
            return null;
        }

        if (! $compressed) {
            return strlen($decoded) <= self::MAX_INVOICE_DATA_BYTES ? $decoded : null;
        }

        $inflated = @gzdecode($decoded, self::MAX_INVOICE_DATA_BYTES);

        return is_string($inflated) && $inflated !== '' ? $inflated : null;
    }

    /**
     * @return list<NavProcessingResult>
     */
    private function processingResults(SimpleXMLElement $document): array
    {
        $results = [];

        foreach ($document->xpath('//*[local-name()="processingResult"]') ?: [] as $node) {
            $original = $this->child($node, 'originalRequest');
            $results[] = new NavProcessingResult(
                $this->integer($this->child($node, 'index')),
                (string) $this->child($node, 'invoiceStatus'),
                $this->validationMessages($node),
                $original === null || $original === '' ? null : $original,
            );
        }

        return $results;
    }

    /**
     * @return list<NavValidationMessage>
     */
    private function validationMessages(SimpleXMLElement $result): array
    {
        $messages = [];

        foreach ($result->xpath('./*[local-name()="technicalValidationMessages" or local-name()="businessValidationMessages"]') ?: [] as $node) {
            $level = $this->child($node, 'validationResultCode');
            $code = $this->child($node, 'validationErrorCode');
            $pointer = $node->xpath('./*[local-name()="pointer"]');
            $tag = is_array($pointer) && $pointer !== [] ? $this->child($pointer[0], 'tag') : null;
            $line = is_array($pointer) && $pointer !== [] ? $this->child($pointer[0], 'line') : null;

            $messages[] = new NavValidationMessage(
                in_array($level, [NavValidationMessage::ERROR, NavValidationMessage::WARN, NavValidationMessage::INFO], true) ? $level : NavValidationMessage::ERROR,
                $code !== null && preg_match('/^[A-Za-z0-9_.:\-]{1,64}$/D', $code) === 1 ? $code : null,
                $tag !== null && preg_match('/^[A-Za-z0-9_.:\/\[\]\-]{1,128}$/D', $tag) === 1 ? $tag : null,
                $line !== null && ctype_digit($line) ? (int) $line : null,
            );
        }

        return $messages;
    }

    private function child(SimpleXMLElement $node, string $name): ?string
    {
        $nodes = $node->xpath('./*[local-name()="'.$name.'"]');

        if (! is_array($nodes) || $nodes === []) {
            return null;
        }

        return trim((string) $nodes[0]);
    }

    private function integer(?string $value): int
    {
        return $value !== null && ctype_digit($value) ? (int) $value : 0;
    }

    /**
     * @param  list<array{operation: string, content: string}>  $signedInvoices
     * @return array{0: NavCallResult, 1: SimpleXMLElement|null}
     */
    private function send(
        NavEnvironment $environment,
        string $operation,
        string $rootElement,
        NavTechnicalUserCredentials $credentials,
        string $requestId,
        ?Closure $body = null,
        array $signedInvoices = [],
        int $maxResponseBytes = self::MAX_RESPONSE_BYTES,
    ): array {
        $endpoint = NavEndpoint::for($environment);
        $url = $endpoint->url($operation);
        $this->software->assertUsable($environment);

        if (! $this->throttle->attempt($environment, $operation)) {
            return [new NavCallResult(NavCallOutcome::RetryLater, $requestId, 'THROTTLED'), null];
        }

        $payload = NavRequestXml::build(
            $rootElement,
            $credentials,
            $this->software,
            $requestId,
            new DateTimeImmutable('now', new DateTimeZone('UTC')),
            $body,
            $signedInvoices,
        );

        try {
            $response = Http::accept('application/xml')
                ->withBody($payload, 'application/xml; charset=UTF-8')
                ->withOptions(['allow_redirects' => false])
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::timeoutFor(strlen($payload)))
                ->post($url);
        } catch (Throwable) {
            $result = $this->unreachable($requestId);
            $this->stats->record($operation, false);

            return [$result, null];
        }

        $interpreted = $this->interpret($response, $requestId, $maxResponseBytes);
        $this->stats->record($operation, $interpreted[0]->succeeded());

        return $interpreted;
    }

    /**
     * @return array{0: NavCallResult, 1: SimpleXMLElement|null}
     */
    private function interpret(Response $response, string $requestId, int $maxResponseBytes): array
    {
        $status = $response->status();
        $document = $this->parse($response->body(), $maxResponseBytes);
        $functionCode = $document === null ? null : $this->first($document, 'funcCode');

        if ($response->successful() && $document !== null && $functionCode === 'OK') {
            return [new NavCallResult(NavCallOutcome::Ok, $requestId, null, $status), $document];
        }

        $errorCode = $document === null ? null : $this->first($document, 'errorCode');
        $errorCode = is_string($errorCode) && preg_match('/^[A-Z_]{1,64}$/D', $errorCode) === 1 ? $errorCode : null;
        $outcome = NavErrorClassifier::classify($status, $errorCode);

        return [new NavCallResult($outcome, $requestId, $errorCode ?? 'HTTP_'.$status, $status), null];
    }

    private function parse(string $body, int $maxResponseBytes): ?SimpleXMLElement
    {
        if ($body === '' || strlen($body) > $maxResponseBytes || stripos($body, '<!DOCTYPE') !== false || stripos($body, '<!ENTITY') !== false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $document = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $document instanceof SimpleXMLElement ? $document : null;
    }

    private function first(SimpleXMLElement $document, string $name): ?string
    {
        $nodes = $document->xpath('//*[local-name()="'.$name.'"]');

        if (! is_array($nodes) || $nodes === []) {
            return null;
        }

        return trim((string) $nodes[0]);
    }

    private function decryptToken(SimpleXMLElement $document, string $exchangeKey): ?string
    {
        $encoded = $this->first($document, 'encodedExchangeToken');

        if ($encoded === null || strlen($exchangeKey) !== 16) {
            return null;
        }

        $encrypted = base64_decode($encoded, true);

        if (! is_string($encrypted)) {
            return null;
        }

        $token = openssl_decrypt($encrypted, 'aes-128-ecb', $exchangeKey, OPENSSL_RAW_DATA);

        return is_string($token) && trim($token) !== '' ? trim($token) : null;
    }

    private function missing(string $requestId): NavCallResult
    {
        return new NavCallResult(NavCallOutcome::Halted, $requestId, 'CREDENTIALS_MISSING');
    }

    private function unreachable(string $requestId): NavCallResult
    {
        return new NavCallResult(NavCallOutcome::RetryLater, $requestId, 'UNREACHABLE', null, true);
    }
}

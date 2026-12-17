<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Console;

use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLine;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLineOperation;
use FountainTrade\Invoicing\Contracts\Country\DocumentBuyer;
use FountainTrade\Invoicing\Contracts\Country\DocumentCorrection;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Nav\NavEndpoint;
use FountainTrade\InvoicingHu\Nav\NavInvoiceOperation;
use FountainTrade\InvoicingHu\Nav\NavRequestSigner;
use FountainTrade\InvoicingHu\Nav\NavRequestXml;
use FountainTrade\InvoicingHu\Nav\NavSoftware;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataBuilder;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataUnbuildable;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;
use Throwable;
use XMLWriter;

final class MeasureNavCommand extends Command
{
    public const string NAME = 'ft:invoicing-hu:measure';

    private const array CASES = ['base', 'rounding-line', 'rounding-rate', 'mixed', 'hash', 'hash-malformed', 'modify', 'storno', 'modify-early', 'duplicate', 'check', 'inbound', 'list', 'bad-timestamp', 'repeat-request-id', 'large', 'exempt', 'status', 'token'];

    protected $signature = self::NAME.' {case : one of the measurement cases} {--tenant= : Tenant id whose stored test credentials are used} {--buyer-tax-number= : 8-digit tax number of the buyer (default: the seller)} {--days=1 : Window length in days for the inbound case} {--lines=100 : Number of lines for the large case} {--seller-status= : general or vat_exempt (default: the tenant profile)} {--first-line=3 : First line number of the correcting document} {--operation=modify : modify or create, the lineOperation of the correcting lines} {--reference-start= : First lineNumberReference of created correcting lines (default: the line number)} {--original= : Invoice number of an existing original; skips creating one} {--index=1 : modificationIndex of the correcting document} {--transaction= : Transaction id to query (status case)} {--number= : Invoice number to look up (check case)}';

    protected $description = 'Run one OI11 measurement against the NAV Online Számla TEST host and print the classified result (no secrets).';

    private string $ownDigits = '';

    private string $ownFull = '';

    public function handle(
        ManagesTenantContext $tenants,
        TenantContext $context,
        NavTechnicalUserSettingsDirectory $directory,
        TenantInvoiceProfileDirectory $profiles,
        NavClient $client,
        NavSoftware $software,
        InvoiceDataBuilder $builder,
    ): int {
        $case = (string) $this->argument('case');
        $tenant = $this->option('tenant');

        if (! in_array($case, self::CASES, true) || ! is_string($tenant) || preg_match('/^[1-9][0-9]*$/D', $tenant) !== 1) {
            $this->components->error('Use one of: '.implode(', ', self::CASES).' and a numeric --tenant.');

            return self::INVALID;
        }

        if (! $context->exists($tenant)) {
            $this->components->error('Unknown tenant.');

            return self::FAILURE;
        }

        try {
            $tenants->runAs($tenant, function () use ($case, $tenant, $directory, $profiles, $client, $software, $builder): void {
                $credentials = $directory->credentials(NavEnvironment::Test);
                $profile = $profiles->current();

                if ($credentials === null || ! $credentials->configured() || $profile === null || $profile->taxNumber === null) {
                    $this->components->error('The tenant has no complete test credentials or seller profile.');

                    return;
                }

                $this->ownFull = $profile->taxNumber;
                $this->ownDigits = substr($profile->taxNumber, 0, 8);
                $this->measure($case, (int) $tenant, $credentials, InvoiceSellerSnapshot::fromTenantProfile($profile), $client, $software, $builder);
            });
        } catch (Throwable $failure) {
            $this->components->error('The measurement stopped: '.$failure::class);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function measure(string $case, int $tenant, NavTechnicalUserCredentials $credentials, InvoiceSellerSnapshot $seller, NavClient $client, NavSoftware $software, InvoiceDataBuilder $builder): void
    {
        $status = $this->option('seller-status');

        if (in_array($status, ['general', 'vat_exempt'], true)) {
            $seller = $this->withStatus($seller, (string) $status);
        }

        $this->line('case: '.$case);
        $this->line('host: '.NavEndpoint::TEST_HOST);
        $this->line('seller_vat_status: '.$seller->vatStatus);
        $buyerOption = $this->option('buyer-tax-number');
        $buyerDigits = is_string($buyerOption) && preg_match('/^[0-9]{8}$/D', $buyerOption) === 1 ? $buyerOption : $this->ownDigits;
        $buyer = $this->buyer($buyerDigits, $seller);
        $submit = fn (array $lines, ?string $hash = null): ?string => $this->submit($tenant, $credentials, $client, $software, $builder, $seller, $buyer, array_values($lines), $hash);

        match ($case) {
            'base' => $submit([$this->line1(1, 'Measurement base', 1000, 2700, 'standard')]),
            'rounding-line' => $submit([
                $this->line1(1, 'Rounding A', 5, 2700, 'standard'),
                $this->line1(2, 'Rounding B', 5, 2700, 'standard'),
                $this->line1(3, 'Rounding C', 5, 2700, 'standard'),
            ]),
            'rounding-rate' => $submit([
                $this->line1(1, 'Rounding A', 5, 2700, 'standard', 1),
                $this->line1(2, 'Rounding B', 5, 2700, 'standard', 1),
                $this->line1(3, 'Rounding C', 5, 2700, 'standard', 2),
            ]),
            'mixed' => $submit([
                $this->line1(1, 'Standard rate', 1003, 2700, 'standard'),
                $this->line1(2, 'Reduced five', 333, 500, 'reduced_2'),
                $this->line1(3, 'Reduced eighteen', 777, 1800, 'reduced_1'),
            ]),
            'hash' => $submit([$this->line1(1, 'Hash measurement', 1000, 2700, 'standard')], strtoupper(hash('sha3-512', 'oi11-measurement-'.random_int(1, PHP_INT_MAX)))),
            'hash-malformed' => $submit([$this->line1(1, 'Hash measurement', 1000, 2700, 'standard')], 'ABC123'),
            'exempt' => $submit([$this->raw(1, 'Exempt measurement', '1', 1000, 0, 'aam', 1000, 0)]),
            'large' => $submit($this->manyLines(max(1, min(14000, (int) $this->option('lines'))))),
            'modify', 'storno', 'modify-early' => $this->correction($case, $tenant, $credentials, $client, $software, $builder, $seller, $buyer),
            'duplicate' => $this->duplicate($tenant, $credentials, $client, $software, $builder, $seller, $buyer),
            'check' => $this->check($credentials, $software),
            'inbound' => $this->inbound($credentials, $software),
            'list' => $this->listTransactions($credentials, $software),
            'status' => $this->status($credentials, $software),
            'token' => $this->report($this->send($credentials, $software, 'tokenExchange', 'TokenExchangeRequest', null)),
            'bad-timestamp' => $this->badTimestamp($credentials, $software),
            'repeat-request-id' => $this->repeatRequestId($credentials, $software),
            default => null,
        };
    }

    /**
     * @return list<InvoiceLineData>
     */
    private function manyLines(int $count): array
    {
        $lines = [];

        for ($number = 1; $number <= $count; $number++) {
            $lines[] = $this->line1($number, 'Large measurement line '.$number, 100, 2700, 'standard');
        }

        return $lines;
    }

    /**
     * @param  list<InvoiceLineData>  $lines
     */
    private function submit(int $tenant, NavTechnicalUserCredentials $credentials, NavClient $client, NavSoftware $software, InvoiceDataBuilder $builder, InvoiceSellerSnapshot $seller, DocumentBuyer $buyer, array $lines, ?string $hash = null, ?string $number = null, bool $wait = true): ?string
    {
        $number ??= $this->number();

        try {
            $xml = $builder->build($this->draft($tenant, $seller, $buyer, $lines), $number);
        } catch (InvoiceDataUnbuildable $unbuildable) {
            $this->line('builder: refused '.implode(',', $unbuildable->problems));

            return null;
        }

        $this->line('xml_bytes: '.strlen($xml));
        $this->line('lines: '.count($lines));

        return $this->transmit($credentials, $client, $software, [new NavInvoiceOperation(NavInvoiceOperation::CREATE, $xml, $hash)], $number, $wait);
    }

    private function correction(string $case, int $tenant, NavTechnicalUserCredentials $credentials, NavClient $client, NavSoftware $software, InvoiceDataBuilder $builder, InvoiceSellerSnapshot $seller, DocumentBuyer $buyer): void
    {
        $existing = $this->option('original');
        $original = is_string($existing) && $existing !== '' ? $existing : $this->number();
        $transaction = $existing === null || $existing === '' ? $this->submit($tenant, $credentials, $client, $software, $builder, $seller, $buyer, [$this->line1(1, 'Original line', 1000, 2700, 'standard'), $this->line1(2, 'Second line', 2000, 500, 'reduced_2')], null, $original, $case !== 'modify-early') : 'existing';

        if ($transaction === null) {
            return;
        }

        $storno = $case === 'storno';
        $first = max(1, (int) $this->option('first-line'));
        $operation = $this->option('operation') === 'create' ? CorrectionLineOperation::Create : CorrectionLineOperation::Modify;
        $referenceStart = $this->option('reference-start');
        $reference = static fn (int $number, int $original): int => $operation === CorrectionLineOperation::Create ? (is_string($referenceStart) && $referenceStart !== '' ? (int) $referenceStart + $number - $first : $number) : $original;
        $lines = $storno
            ? [
                new CorrectionLine($first, $reference($first, 1), $operation, $this->raw($first, 'Original line', '-1', 1000, 2700, 'standard', -1000, -270)),
                new CorrectionLine($first + 1, $reference($first + 1, 2), $operation, $this->raw($first + 1, 'Second line', '-1', 2000, 500, 'reduced_2', -2000, -100)),
            ]
            : [
                new CorrectionLine($first, $reference($first, 1), $operation, $this->raw($first, 'Original line', '1', 1000, 2700, 'standard', 1000, 270)),
                new CorrectionLine($first + 1, $reference($first + 1, $first + 1), CorrectionLineOperation::Create, $this->raw($first + 1, 'Added line', '1', 500, 2700, 'standard', 500, 135)),
            ];
        $draft = $this->draft($tenant, $seller, $buyer, array_map(static fn (CorrectionLine $line): InvoiceLineData => $line->line, $lines), $storno ? InvoiceType::Storno : InvoiceType::Modification, 99);
        $number = $this->number();

        try {
            $xml = $builder->buildCorrection($draft, $number, $original, new DocumentCorrection(max(1, (int) $this->option('index')), $lines));
        } catch (InvoiceDataUnbuildable $unbuildable) {
            $this->line('builder: refused '.implode(',', $unbuildable->problems));

            return;
        }

        $this->line('correction: '.($storno ? 'STORNO' : 'MODIFY').' first_line='.$first.' operation='.$operation->value.' modification_index='.max(1, (int) $this->option('index')).' original_waited='.($case === 'modify-early' ? 'no' : 'yes'));
        $this->transmit($credentials, $client, $software, [new NavInvoiceOperation($storno ? NavInvoiceOperation::STORNO : NavInvoiceOperation::MODIFY, $xml)], $number);

        if ($case === 'modify-early') {
            $this->line('original_after_early_correction:');
            if ($transaction !== 'existing') {
                $this->poll($credentials, $software, $transaction, microtime(true));
            }
        }
    }

    private function duplicate(int $tenant, NavTechnicalUserCredentials $credentials, NavClient $client, NavSoftware $software, InvoiceDataBuilder $builder, InvoiceSellerSnapshot $seller, DocumentBuyer $buyer): void
    {
        $number = $this->number();
        $lines = [$this->line1(1, 'Duplicate', 1000, 2700, 'standard')];
        $this->submit($tenant, $credentials, $client, $software, $builder, $seller, $buyer, $lines, null, $number);
        $this->line('second_submission:');
        $this->submit($tenant, $credentials, $client, $software, $builder, $seller, $buyer, $lines, null, $number);
    }

    private function check(NavTechnicalUserCredentials $credentials, NavSoftware $software): void
    {
        $existing = $this->option('number');
        $numbers = is_string($existing) && $existing !== '' ? [$existing, 'OI11-DOES-NOT-EXIST-1'] : ['OI11-DOES-NOT-EXIST-1'];

        foreach ($numbers as $number) {
            $this->line('invoice_number: '.$number);
            $this->report($this->send($credentials, $software, 'queryInvoiceCheck', 'QueryInvoiceCheckRequest', static function (XMLWriter $writer) use ($number): void {
                $writer->startElement('invoiceNumberQuery');
                $writer->writeElement('invoiceNumber', $number);
                $writer->writeElement('invoiceDirection', 'OUTBOUND');
                $writer->endElement();
            }));
        }
    }

    private function inbound(NavTechnicalUserCredentials $credentials, NavSoftware $software): void
    {
        $days = max(1, (int) $this->option('days'));
        $to = CarbonImmutable::now('Europe/Budapest')->startOfDay();
        $from = $to->subDays($days - 1);
        $this->line('window_days: '.$days);
        $this->line('direction: INBOUND');

        $this->report($this->send($credentials, $software, 'queryInvoiceDigest', 'QueryInvoiceDigestRequest', static function (XMLWriter $writer) use ($from, $to): void {
            $writer->writeElement('page', '1');
            $writer->writeElement('invoiceDirection', 'INBOUND');
            $writer->startElement('invoiceQueryParams');
            $writer->startElement('mandatoryQueryParams');
            $writer->startElement('invoiceIssueDate');
            $writer->writeElement('dateFrom', $from->format('Y-m-d'));
            $writer->writeElement('dateTo', $to->format('Y-m-d'));
            $writer->endElement();
            $writer->endElement();
            $writer->endElement();
        }));
    }

    private function status(NavTechnicalUserCredentials $credentials, NavSoftware $software): void
    {
        $transaction = $this->option('transaction');

        if (! is_string($transaction) || preg_match('/^[+a-zA-Z0-9_]{1,30}$/D', $transaction) !== 1) {
            $this->line('transaction: invalid');

            return;
        }

        $this->report($this->send($credentials, $software, 'queryTransactionStatus', 'QueryTransactionStatusRequest', static function (XMLWriter $writer) use ($transaction): void {
            $writer->writeElement('transactionId', $transaction);
            $writer->writeElement('returnOriginalRequest', 'true');
        }));
    }

    private function listTransactions(NavTechnicalUserCredentials $credentials, NavSoftware $software): void
    {
        $to = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $from = $to->modify('-6 hours');

        $this->report($this->send($credentials, $software, 'queryTransactionList', 'QueryTransactionListRequest', static function (XMLWriter $writer) use ($from, $to): void {
            $writer->writeElement('page', '1');
            $writer->startElement('insDate');
            $writer->writeElement('dateTimeFrom', NavRequestSigner::headerTimestamp($from));
            $writer->writeElement('dateTimeTo', NavRequestSigner::headerTimestamp($to));
            $writer->endElement();
        }));
    }

    private function badTimestamp(NavTechnicalUserCredentials $credentials, NavSoftware $software): void
    {
        foreach ([60, 300, 900, 3600, 7200, 86400, -60, -600, -3600] as $skew) {
            $this->line('skew_seconds: '.($skew > 0 ? '-' : '+').abs($skew));
            $this->report($this->send($credentials, $software, 'queryTaxpayer', 'QueryTaxpayerRequest', static function (XMLWriter $writer): void {
                $writer->writeElement('taxNumber', '00000000');
            }, now: new DateTimeImmutable(($skew > 0 ? '-' : '+').abs($skew).' seconds', new DateTimeZone('UTC'))));
        }
    }

    private function repeatRequestId(NavTechnicalUserCredentials $credentials, NavSoftware $software): void
    {
        $requestId = NavRequestSigner::requestId();

        foreach ([1, 2] as $attempt) {
            $this->line('attempt: '.$attempt);
            $this->report($this->send($credentials, $software, 'queryTaxpayer', 'QueryTaxpayerRequest', static function (XMLWriter $writer): void {
                $writer->writeElement('taxNumber', '00000000');
            }, requestId: $requestId));
        }
    }

    /**
     * @param  list<NavInvoiceOperation>  $operations
     */
    private function transmit(NavTechnicalUserCredentials $credentials, NavClient $client, NavSoftware $software, array $operations, string $number, bool $wait = true): ?string
    {
        $this->line('invoice_number: '.$number);
        $exchange = $client->tokenExchange(NavEnvironment::Test, $credentials);

        if ($exchange->token === null) {
            $this->line('token: failed '.($exchange->call->errorCode ?? '-'));

            return null;
        }

        $token = $exchange->token;
        $signed = array_map(static fn (NavInvoiceOperation $operation): array => ['operation' => $operation->operation, 'content' => $operation->encoded()], $operations);
        $submitted = microtime(true);
        $response = $this->send($credentials, $software, 'manageInvoice', 'ManageInvoiceRequest', static function (XMLWriter $writer) use ($token, $operations): void {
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
        }, $signed);

        $document = $this->report($response);
        $transactionId = $document === null ? null : $this->first($document, 'transactionId');

        if ($transactionId !== null && $wait) {
            $this->poll($credentials, $software, $transactionId, $submitted);
        }

        return $transactionId;
    }

    private function poll(NavTechnicalUserCredentials $credentials, NavSoftware $software, string $transactionId, float $submitted): void
    {
        for ($attempt = 1; $attempt <= 30; $attempt++) {
            sleep(2);

            $response = $this->send($credentials, $software, 'queryTransactionStatus', 'QueryTransactionStatusRequest', static function (XMLWriter $writer) use ($transactionId): void {
                $writer->writeElement('transactionId', $transactionId);
            }, quiet: true);

            $document = $this->parse($response);
            $statuses = $document === null ? [] : $this->all($document, 'invoiceStatus');
            $elapsed = number_format(microtime(true) - $submitted, 1);
            $pending = $statuses === [] || array_intersect($statuses, ['RECEIVED', 'PROCESSING', 'SAVED']) !== [];

            if ($document === null || ! $pending) {
                $this->line('status_final (+'.$elapsed.' s after submit, poll '.$attempt.'):');
                $this->report($response);

                return;
            }

            $this->line('status_poll '.$attempt.' (+'.$elapsed.' s): '.implode(',', $statuses));
        }

        $this->line('status_final: still pending after 60 s');
    }

    /**
     * @param  list<array{operation: string, content: string}>  $signed
     */
    private function send(NavTechnicalUserCredentials $credentials, NavSoftware $software, string $operation, string $root, ?Closure $body, array $signed = [], ?DateTimeImmutable $now = null, ?string $requestId = null, bool $quiet = false): Response
    {
        $requestId ??= NavRequestSigner::requestId();
        $payload = NavRequestXml::build($root, $credentials, $software, $requestId, $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')), $body, $signed);
        $started = microtime(true);
        $response = Http::accept('application/xml')
            ->withBody($payload, 'application/xml; charset=UTF-8')
            ->withOptions(['allow_redirects' => false])
            ->connectTimeout(5)
            ->timeout(60)
            ->post(NavEndpoint::for(NavEnvironment::Test)->url($operation));

        if (! $quiet) {
            $this->line('request: '.$operation.' request_id='.$requestId.' duration_ms='.(int) ((microtime(true) - $started) * 1000).' payload_bytes='.strlen($payload));
        }

        return $response;
    }

    private function report(Response $response): ?SimpleXMLElement
    {
        $document = $this->parse($response);
        $this->line('http_status: '.$response->status());

        if ($document === null) {
            $this->line('body: unparsable ('.strlen($response->body()).' bytes) '.$this->mask(substr($response->body(), 0, 200)));

            return null;
        }

        foreach (['funcCode', 'errorCode', 'message', 'transactionId', 'tokenValidityFrom', 'tokenValidityTo', 'currentPage', 'availablePage', 'invoiceCheckResult', 'taxpayerValidity'] as $field) {
            foreach ($this->all($document, $field) as $value) {
                $this->line($field.': '.$this->mask($value));
            }
        }

        foreach ($document->xpath('//*[local-name()="processingResult"]') ?: [] as $node) {
            $this->line('result index='.$this->child($node, 'index').' status='.$this->child($node, 'invoiceStatus'));

            foreach ($node->xpath('./*[local-name()="technicalValidationMessages" or local-name()="businessValidationMessages"]') ?: [] as $message) {
                $pointer = $message->xpath('./*[local-name()="pointer"]');
                $tag = is_array($pointer) && $pointer !== [] ? $this->child($pointer[0], 'tag') : null;
                $this->line('  '.$message->getName().': '.$this->child($message, 'validationResultCode').' '.$this->child($message, 'validationErrorCode').' tag='.($tag ?? '-').' message='.$this->mask((string) $this->child($message, 'message')));
            }
        }

        foreach ($document->xpath('//*[local-name()="invoiceDigest"]') ?: [] as $digest) {
            $this->line('digest: operation='.$this->child($digest, 'invoiceOperation').' category='.$this->child($digest, 'invoiceCategory').' issue='.$this->child($digest, 'invoiceIssueDate').' number='.$this->mask((string) $this->child($digest, 'invoiceNumber')));
        }

        $this->line('digests: '.count($document->xpath('//*[local-name()="invoiceDigest"]') ?: []).' transactions_listed: '.count($document->xpath('//*[local-name()="transaction"]') ?: []));

        return $document;
    }

    private function parse(Response $response): ?SimpleXMLElement
    {
        $body = $response->body();

        if ($body === '' || stripos($body, '<!DOCTYPE') !== false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $document = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $document === false ? null : $document;
    }

    /**
     * @return list<string>
     */
    private function all(SimpleXMLElement $document, string $name): array
    {
        $values = [];

        foreach ($document->xpath('//*[local-name()="'.$name.'"]') ?: [] as $node) {
            if (count($node->children()) === 0) {
                $values[] = trim((string) $node);
            }
        }

        return $values;
    }

    private function first(SimpleXMLElement $document, string $name): ?string
    {
        return $this->all($document, $name)[0] ?? null;
    }

    private function child(SimpleXMLElement $node, string $name): ?string
    {
        $nodes = $node->xpath('./*[local-name()="'.$name.'"]');

        return is_array($nodes) && $nodes !== [] ? trim((string) $nodes[0]) : null;
    }

    private function mask(string $text): string
    {
        if ($this->ownFull !== '') {
            $text = str_replace([$this->ownFull, str_replace('-', '', $this->ownFull)], '<own-tax-number>', $text);
        }

        if ($this->ownDigits !== '') {
            $text = str_replace($this->ownDigits, '<own-taxpayer-id>', $text);
        }

        return mb_substr($text, 0, 600);
    }

    private function withStatus(InvoiceSellerSnapshot $seller, string $status): InvoiceSellerSnapshot
    {
        return new InvoiceSellerSnapshot(
            $seller->legalName,
            $seller->shortName,
            $seller->companyType,
            $seller->taxNumber,
            $seller->groupTaxNumber,
            $seller->euVatNumber,
            $seller->registrationNumber,
            $seller->statisticalCode,
            $status,
            $seller->countryCode,
            $seller->postalCode,
            $seller->city,
            $seller->streetName,
            $seller->streetType,
            $seller->houseNumber,
            $seller->state,
            $seller->mailingAddress,
            $seller->bankName,
            $seller->bankAccount,
            $seller->iban,
            $seller->swift,
            $seller->defaultPaymentMethod,
            $seller->defaultPaymentTermsDays,
        );
    }

    private function number(): string
    {
        return 'OI11-'.CarbonImmutable::now('UTC')->format('ymdHis').'-'.random_int(100, 999);
    }

    private function buyer(string $digits, InvoiceSellerSnapshot $seller): DocumentBuyer
    {
        return new DocumentBuyer(
            name: 'OI11 Measurement Buyer',
            taxNumber: $digits.'-2-'.substr((string) $seller->taxNumber, 11, 2),
            euVatNumber: null,
            taxpayerStatus: BuyerTaxpayerStatus::DomesticTaxpayer,
            countryCode: 'HU',
            postalCode: $seller->postalCode,
            city: $seller->city,
            addressLine: $seller->streetName.' '.($seller->houseNumber ?? '1'),
            street: null,
            houseNumber: null,
        );
    }

    private function line1(int $number, string $description, int $net, int $rateBasisPoints, string $code, ?int $vatOverride = null): InvoiceLineData
    {
        $vat = $vatOverride ?? intdiv($net * $rateBasisPoints + 5000, 10000);

        return $this->raw($number, $description, '1', $net, $rateBasisPoints, $code, $net, $vat);
    }

    private function raw(int $number, string $description, string $quantity, int $unitNet, int $rateBasisPoints, string $code, int $net, int $vat): InvoiceLineData
    {
        return new InvoiceLineData($number, $description, $quantity, $unitNet, $rateBasisPoints, $net, $vat, $net + $vat, 'db', $code, match (true) {
            $code === 'aam' => VatTreatment::SubjectExempt,
            $rateBasisPoints === 2700 => VatTreatment::Standard,
            default => VatTreatment::Reduced,
        });
    }

    /**
     * @param  list<InvoiceLineData>  $lines
     */
    private function draft(int $tenant, InvoiceSellerSnapshot $seller, DocumentBuyer $buyer, array $lines, InvoiceType $type = InvoiceType::Normal, ?int $original = null): DocumentDraft
    {
        $summary = [];

        foreach ($lines as $line) {
            $key = $line->vatRateBasisPoints.'|'.$line->vatRateCode;
            $current = $summary[$key] ?? new VatSummaryLine($line->vatRateBasisPoints, $line->vatRateCode, 0, 0, 0);
            $summary[$key] = new VatSummaryLine($current->vatRateBasisPoints, $current->vatRateCode, $current->netTotal + $line->netTotal, $current->vatTotal + $line->vatTotal, $current->grossTotal + $line->grossTotal);
        }

        $today = CarbonImmutable::now('Europe/Budapest')->startOfDay();

        return new DocumentDraft(
            tenantId: $tenant,
            type: $type,
            seller: $seller,
            buyer: $buyer,
            currencyCode: 'HUF',
            exchangeRate: null,
            netTotal: array_sum(array_map(static fn (InvoiceLineData $line): int => $line->netTotal, $lines)),
            vatTotal: array_sum(array_map(static fn (InvoiceLineData $line): int => $line->vatTotal, $lines)),
            grossTotal: array_sum(array_map(static fn (InvoiceLineData $line): int => $line->grossTotal, $lines)),
            lines: $lines,
            vatSummary: array_values($summary),
            invoiceDate: $today,
            fulfillmentDate: $today,
            dueDate: $today->addDays(8),
            paymentMethod: 'transfer',
            languageCode: 'hu',
            appearance: InvoiceAppearance::Electronic,
            cashAccounting: false,
            originalInvoiceId: $original,
            note: null,
        );
    }
}

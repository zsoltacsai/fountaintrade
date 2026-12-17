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
use FountainTrade\Invoicing\Contracts\Country\DocumentExchangeRate;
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
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use LogicException;
use SimpleXMLElement;
use Throwable;
use XMLWriter;

final class MeasureNavCommand extends Command
{
    public const string NAME = 'ft:invoicing-hu:measure';

    private const array CASES = ['base', 'rounding-line', 'rounding-rate', 'mixed', 'hash', 'hash-malformed', 'modify', 'storno', 'modify-early', 'duplicate', 'check', 'inbound', 'list', 'bad-timestamp', 'repeat-request-id', 'large', 'exempt', 'status', 'token', 'foreign', 'foreign-rounding'];

    protected $signature = self::NAME.' {case : one of the measurement cases} {--tenant= : Tenant id whose stored test credentials are used} {--buyer-tax-number= : 8-digit tax number of the buyer (default: the seller)} {--days=1 : Window length in days for the inbound case} {--lines=100 : Number of lines for the large case} {--seller-status= : general or vat_exempt (default: the tenant profile)} {--first-line=3 : First line number of the correcting document} {--operation=modify : modify or create, the lineOperation of the correcting lines} {--reference-start= : First lineNumberReference of created correcting lines (default: the line number)} {--original= : Invoice number of an existing original; skips creating one} {--index=1 : modificationIndex of the correcting document} {--transaction= : Transaction id to query (status case)} {--run= : Run id; repeat the command with the same id to resume an interrupted submission} {--number= : Invoice number to look up (check case)} {--currency=HUF : Invoice currency of the foreign cases} {--rate= : Exchange rate of the foreign cases, up to six decimals} {--rate-source=mnb : Source of the exchange rate: mnb, ecb or manual:<name>}';

    protected $description = 'Run one OI11 measurement against the NAV Online Számla TEST host and print the classified result (no secrets).';

    private string $ownDigits = '';

    private string $ownFull = '';

    private MeasurementJournal $journal;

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

        if (str_starts_with($case, 'foreign') && ($this->currency() === 'HUF' || $this->exchangeRate(CarbonImmutable::now('Europe/Budapest')) === null)) {
            $this->components->error('The foreign cases need --currency (not HUF) and --rate with up to six decimals.');

            return self::INVALID;
        }

        if (! $context->exists($tenant)) {
            $this->components->error('Unknown tenant.');

            return self::FAILURE;
        }

        $run = $this->option('run');

        if ($run !== null && preg_match('/^[A-Za-z0-9_-]{1,40}$/D', (string) $run) !== 1) {
            $this->components->error('The run id may contain letters, digits, dashes and underscores only.');

            return self::INVALID;
        }

        $run = $run === null ? bin2hex(random_bytes(6)) : (string) $run;
        $this->journal = MeasurementJournal::open((int) $tenant, $run);
        $this->line('run: '.$run);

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
            'foreign' => $submit([
                $this->line1(1, 'Foreign standard', 100000, 2700, 'standard'),
                $this->line1(2, 'Foreign reduced five', 33333, 500, 'reduced_2'),
                $this->line1(3, 'Foreign reduced eighteen', 77777, 1800, 'reduced_1'),
            ]),
            'foreign-rounding' => $submit([
                $this->line1(1, 'Foreign rounding A', 5, 2700, 'standard', 1),
                $this->line1(2, 'Foreign rounding B', 5, 2700, 'standard', 1),
                $this->line1(3, 'Foreign rounding C', 5, 2700, 'standard', 1),
                $this->line1(4, 'Foreign rounding D', 17, 500, 'reduced_2', 1),
            ]),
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
    private function submit(int $tenant, NavTechnicalUserCredentials $credentials, NavClient $client, NavSoftware $software, InvoiceDataBuilder $builder, InvoiceSellerSnapshot $seller, DocumentBuyer $buyer, array $lines, ?string $hash = null, string $step = 'submit', bool $wait = true): ?string
    {
        $stored = $this->journal->step($step);

        if ($stored !== null) {
            return $this->transmit($credentials, $client, $software, $step, $this->operationOf($stored), $stored['number'], $wait);
        }

        $number = $this->number();

        try {
            $xml = $builder->build($this->draft($tenant, $seller, $buyer, $lines), $number);
        } catch (InvoiceDataUnbuildable $unbuildable) {
            $this->line('builder: refused '.implode(',', $unbuildable->problems));

            return null;
        }

        $this->line('xml_bytes: '.strlen($xml));
        $this->line('lines: '.count($lines));

        return $this->transmit($credentials, $client, $software, $step, new NavInvoiceOperation(NavInvoiceOperation::CREATE, $xml, $hash), $number, $wait);
    }

    /**
     * @param  array{number: string, operation: string, xml: string, hash: string|null, request_id: string, state: string, transaction_id: string|null, sent_at: string|null}  $stored
     */
    private function operationOf(array $stored): NavInvoiceOperation
    {
        return new NavInvoiceOperation($stored['operation'], (string) base64_decode($stored['xml'], true), $stored['hash']);
    }

    private function correction(string $case, int $tenant, NavTechnicalUserCredentials $credentials, NavClient $client, NavSoftware $software, InvoiceDataBuilder $builder, InvoiceSellerSnapshot $seller, DocumentBuyer $buyer): void
    {
        $existing = $this->option('original');
        $provided = is_string($existing) && $existing !== '';
        $transaction = $provided ? 'existing' : $this->submit($tenant, $credentials, $client, $software, $builder, $seller, $buyer, [$this->line1(1, 'Original line', 1000, 2700, 'standard'), $this->line1(2, 'Second line', 2000, 500, 'reduced_2')], null, 'original', $case !== 'modify-early');

        if ($transaction === null) {
            return;
        }

        $original = $provided ? $existing : $this->entry('original')['number'];
        $stored = $this->journal->step('correction');

        if ($stored !== null) {
            $this->transmit($credentials, $client, $software, 'correction', $this->operationOf($stored), $stored['number']);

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
        $this->transmit($credentials, $client, $software, 'correction', new NavInvoiceOperation($storno ? NavInvoiceOperation::STORNO : NavInvoiceOperation::MODIFY, $xml), $number);

        if ($case === 'modify-early') {
            $this->line('original_after_early_correction:');
            if ($transaction !== 'existing') {
                $this->poll($credentials, $software, $transaction, microtime(true));
            }
        }
    }

    private function duplicate(int $tenant, NavTechnicalUserCredentials $credentials, NavClient $client, NavSoftware $software, InvoiceDataBuilder $builder, InvoiceSellerSnapshot $seller, DocumentBuyer $buyer): void
    {
        $this->submit($tenant, $credentials, $client, $software, $builder, $seller, $buyer, [$this->line1(1, 'Duplicate', 1000, 2700, 'standard')], null, 'first');
        $first = $this->journal->step('first');

        if ($first === null) {
            return;
        }

        $this->line('second_submission:');
        $second = $this->journal->step('second') ?? $first;
        $this->transmit($credentials, $client, $software, 'second', $this->operationOf($second), $first['number']);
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

        $document = $this->report($this->send($credentials, $software, 'queryTransactionStatus', 'QueryTransactionStatusRequest', static function (XMLWriter $writer) use ($transaction): void {
            $writer->writeElement('transactionId', $transaction);
            $writer->writeElement('returnOriginalRequest', 'true');
        }));

        $number = $this->option('number');

        if ($document !== null && is_string($number) && $number !== '') {
            $this->line('original_request_contains_number: '.($this->originalRequestHas($document, $number) ? 'yes' : 'no'));
        }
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

    private function transmit(NavTechnicalUserCredentials $credentials, NavClient $client, NavSoftware $software, string $step, NavInvoiceOperation $operation, string $number, bool $wait = true): ?string
    {
        $this->line('invoice_number: '.$number);
        $entry = $this->journal->step($step) ?? [
            'number' => $number,
            'operation' => $operation->operation,
            'xml' => base64_encode($operation->xml),
            'hash' => $operation->electronicInvoiceHash,
            'request_id' => NavRequestSigner::requestId(),
            'state' => 'prepared',
            'transaction_id' => null,
            'sent_at' => null,
        ];
        $this->journal->put($step, $entry);
        $submitted = microtime(true);

        if ($entry['state'] === 'rejected') {
            $this->line('resume: the previous attempt was rejected by the authority; nothing is resent');

            return null;
        }

        $transactionId = $entry['transaction_id'];

        if ($transactionId !== null) {
            $this->line('resume: transaction '.$transactionId.' is already known');
        } elseif ($entry['state'] === 'sent') {
            $this->line('resume: the previous attempt may have reached the authority');
            $transactionId = $this->reconcile($credentials, $client, $software, $step);
        } else {
            [$transactionId, $kind] = $this->attempt($credentials, $client, $software, $step);

            if ($kind === 'lost') {
                $transactionId = $this->reconcile($credentials, $client, $software, $step);
            }
        }

        if ($transactionId !== null && $wait) {
            $this->poll($credentials, $software, $transactionId, $submitted);
        }

        return $transactionId;
    }

    /**
     * @return array{number: string, operation: string, xml: string, hash: string|null, request_id: string, state: string, transaction_id: string|null, sent_at: string|null}
     */
    private function entry(string $step): array
    {
        return $this->journal->step($step) ?? throw new LogicException('The submission step was not journaled.');
    }

    /**
     * @return array{0: string|null, 1: string}
     */
    private function attempt(NavTechnicalUserCredentials $credentials, NavClient $client, NavSoftware $software, string $step): array
    {
        $entry = $this->entry($step);
        $operation = $this->operationOf($entry);
        $exchange = $client->tokenExchange(NavEnvironment::Test, $credentials);

        if ($exchange->token === null) {
            $this->line('token: failed '.($exchange->call->errorCode ?? '-'));

            return [null, 'unsent'];
        }

        $token = $exchange->token;
        $entry['state'] = 'sent';
        $entry['sent_at'] = CarbonImmutable::now('UTC')->toIso8601String();
        $this->journal->put($step, $entry);

        try {
            $response = $this->send($credentials, $software, 'manageInvoice', 'ManageInvoiceRequest', static function (XMLWriter $writer) use ($token, $operation): void {
                $writer->writeElement('exchangeToken', $token->value());
                $writer->startElement('invoiceOperations');
                $writer->writeElement('compressedContent', 'false');
                $writer->startElement('invoiceOperation');
                $writer->writeElement('index', '1');
                $writer->writeElement('invoiceOperation', $operation->operation);
                $writer->writeElement('invoiceData', $operation->encoded());

                if ($operation->electronicInvoiceHash !== null) {
                    $writer->startElement('electronicInvoiceHash');
                    $writer->writeAttribute('cryptoType', 'SHA3-512');
                    $writer->text($operation->electronicInvoiceHash);
                    $writer->endElement();
                }

                $writer->endElement();
                $writer->endElement();
            }, [['operation' => $operation->operation, 'content' => $operation->encoded()]], requestId: $entry['request_id']);
        } catch (ConnectionException) {
            $this->line('request: manageInvoice request_id='.$entry['request_id'].' no response (timeout or connection loss)');

            return [null, 'lost'];
        }

        $document = $this->report($response);
        $transactionId = $document === null ? null : $this->first($document, 'transactionId');

        if ($transactionId !== null) {
            $entry['transaction_id'] = $transactionId;
            $entry['state'] = 'accepted';
            $this->journal->put($step, $entry);

            return [$transactionId, 'accepted'];
        }

        $code = $document === null ? null : $this->first($document, 'errorCode');

        if ($document === null || $response->serverError()) {
            return [null, 'lost'];
        }

        if ($code === 'REQUEST_ID_NOT_UNIQUE') {
            return [null, 'duplicate'];
        }

        $entry['state'] = 'rejected';
        $this->journal->put($step, $entry);

        return [null, 'rejected'];
    }

    private function reconcile(NavTechnicalUserCredentials $credentials, NavClient $client, NavSoftware $software, string $step): ?string
    {
        $this->line('reconcile: the outcome of the submission is unknown, the authority is asked before any resend');

        for ($round = 1; $round <= 6; $round++) {
            $entry = $this->entry($step);
            $exists = $this->invoiceExists($credentials, $software, $entry['number']);

            if ($exists === null) {
                $this->line('reconcile: the check failed; nothing is resent');

                return null;
            }

            if ($exists) {
                $transactionId = $this->locate($credentials, $software, $entry);

                if ($transactionId === null) {
                    $this->line('reconcile: the invoice exists but its transaction was not found');

                    return null;
                }

                $entry['transaction_id'] = $transactionId;
                $entry['state'] = 'accepted';
                $this->journal->put($step, $entry);
                $this->line('reconcile: matched transaction '.$transactionId);

                return $transactionId;
            }

            if ($round > 1) {
                $this->line('reconcile: not found, resending with the same request id and invoice number');
                [$transactionId, $kind] = $this->attempt($credentials, $client, $software, $step);

                if ($kind === 'accepted') {
                    return $transactionId;
                }

                if (in_array($kind, ['rejected', 'unsent'], true)) {
                    return null;
                }
            }

            Sleep::for(3)->seconds();
        }

        $this->line('reconcile: still unresolved after 6 rounds');

        return null;
    }

    private function invoiceExists(NavTechnicalUserCredentials $credentials, NavSoftware $software, string $number): ?bool
    {
        try {
            $response = $this->send($credentials, $software, 'queryInvoiceCheck', 'QueryInvoiceCheckRequest', static function (XMLWriter $writer) use ($number): void {
                $writer->startElement('invoiceNumberQuery');
                $writer->writeElement('invoiceNumber', $number);
                $writer->writeElement('invoiceDirection', 'OUTBOUND');
                $writer->endElement();
            }, quiet: true);
        } catch (ConnectionException) {
            return null;
        }

        $document = $this->parse($response);
        $result = $document === null ? null : $this->first($document, 'invoiceCheckResult');

        return $result === null ? null : $result === 'true';
    }

    /**
     * @param  array{number: string, operation: string, xml: string, hash: string|null, request_id: string, state: string, transaction_id: string|null, sent_at: string|null}  $entry
     */
    private function locate(NavTechnicalUserCredentials $credentials, NavSoftware $software, array $entry): ?string
    {
        $from = CarbonImmutable::parse($entry['sent_at'] ?? 'now', 'UTC')->subMinutes(10);
        $to = CarbonImmutable::now('UTC')->addMinute();
        $examined = 0;

        for ($page = 1; $page <= 3; $page++) {
            try {
                $response = $this->send($credentials, $software, 'queryTransactionList', 'QueryTransactionListRequest', static function (XMLWriter $writer) use ($from, $to, $page): void {
                    $writer->writeElement('page', (string) $page);
                    $writer->startElement('insDate');
                    $writer->writeElement('dateTimeFrom', NavRequestSigner::headerTimestamp(DateTimeImmutable::createFromInterface($from)));
                    $writer->writeElement('dateTimeTo', NavRequestSigner::headerTimestamp(DateTimeImmutable::createFromInterface($to)));
                    $writer->endElement();
                }, quiet: true);
            } catch (ConnectionException) {
                return null;
            }

            $list = $this->parse($response);

            if ($list === null) {
                return null;
            }

            foreach ($this->all($list, 'transactionId') as $candidate) {
                if (++$examined > 50) {
                    return null;
                }

                try {
                    $status = $this->send($credentials, $software, 'queryTransactionStatus', 'QueryTransactionStatusRequest', static function (XMLWriter $writer) use ($candidate): void {
                        $writer->writeElement('transactionId', $candidate);
                        $writer->writeElement('returnOriginalRequest', 'true');
                    }, quiet: true);
                } catch (ConnectionException) {
                    return null;
                }

                $document = $this->parse($status);

                if ($document !== null && $this->originalRequestHas($document, $entry['number'])) {
                    return $candidate;
                }
            }

            if ($page >= (int) ($this->first($list, 'availablePage') ?? 1)) {
                break;
            }
        }

        return null;
    }

    private function originalRequestHas(SimpleXMLElement $document, string $number): bool
    {
        foreach ($this->all($document, 'originalRequest') as $value) {
            $decoded = base64_decode($value, true);

            if ($decoded !== false && str_contains($decoded, '<invoiceNumber>'.$number.'</invoiceNumber>')) {
                return true;
            }
        }

        return false;
    }

    private function poll(NavTechnicalUserCredentials $credentials, NavSoftware $software, string $transactionId, float $submitted): void
    {
        for ($attempt = 1; $attempt <= 30; $attempt++) {
            Sleep::for(2)->seconds();

            try {
                $response = $this->send($credentials, $software, 'queryTransactionStatus', 'QueryTransactionStatusRequest', static function (XMLWriter $writer) use ($transactionId): void {
                    $writer->writeElement('transactionId', $transactionId);
                }, quiet: true);
            } catch (ConnectionException) {
                $this->line('status_poll '.$attempt.': no response');

                continue;
            }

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

    private function currency(): string
    {
        $currency = strtoupper((string) $this->option('currency'));

        return preg_match('/^[A-Z]{3}$/D', $currency) === 1 ? $currency : 'HUF';
    }

    private function exchangeRate(CarbonImmutable $date): ?DocumentExchangeRate
    {
        $rate = (string) $this->option('rate');

        if ($this->currency() === 'HUF' || preg_match('/^\d{1,8}(\.\d{1,6})?$/D', $rate) !== 1) {
            return null;
        }

        return new DocumentExchangeRate($rate, (string) $this->option('rate-source'), $date);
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
            currencyCode: $this->currency(),
            exchangeRate: $this->exchangeRate($today),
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

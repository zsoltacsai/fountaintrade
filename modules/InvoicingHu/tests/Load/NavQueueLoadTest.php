<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Load;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSent;
use FountainTrade\Invoicing\Contracts\Country\VatSummaryLine;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Nav\NavCallOutcome;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Nav\NavInvoiceOperation;
use FountainTrade\InvoicingHu\Nav\NavRequestSigner;
use FountainTrade\InvoicingHu\Nav\Xml\InvoiceDataBuilder;
use FountainTrade\InvoicingHu\Reporting\NavInvoiceReporter;
use FountainTrade\InvoicingHu\Tests\Concerns\BuildsHungarianDrafts;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('load')]
final class NavQueueLoadTest extends TestCase
{
    use BuildsHungarianDrafts;
    use PreparesNavKeys;
    use RefreshDatabase;

    private const array LATENCY_MS = ['tokenExchange' => 350, 'manageInvoice' => 300, 'queryTransactionStatus' => 300];

    protected function setUp(): void
    {
        if (getenv('FT_LOAD') !== '1') {
            $this->markTestSkipped('The NAV queue load measurement runs only with FT_LOAD=1.');
        }

        parent::setUp();
    }

    public function test_the_reporter_cost_per_document_without_the_rate_limit(): void
    {
        config(['invoicing-hu.nav.requests_per_second' => 0]);
        [$tenantId] = $this->reportingTenant();
        $count = $this->intFromEnvironment('FT_LOAD_DOCUMENTS', 40);
        $durations = [];
        $from = microtime(true);

        for ($index = 1; $index <= $count; $index++) {
            $started = microtime(true);
            $receipt = $this->reporter()->submit($this->document($tenantId, sprintf('FT-2026/%05d', $index)));
            $this->reporter()->check($receipt);
            $durations[] = (int) round((microtime(true) - $started) * 1000);
        }

        $elapsed = microtime(true) - $from;
        $this->record(['scenario' => 'reporter_cost_unlimited', 'documents' => $count, 'elapsed_s' => round($elapsed, 2), 'documents_per_s' => round($count / $elapsed, 1), 'ms' => $this->percentiles($durations)]);
        $this->assertCount($count, $durations);
    }

    public function test_the_rate_limit_caps_the_submissions_per_second(): void
    {
        config(['invoicing-hu.nav.requests_per_second' => 10]);
        [$tenantId] = $this->reportingTenant();
        $count = $this->intFromEnvironment('FT_LOAD_DOCUMENTS', 40);
        $throttled = 0;
        $from = microtime(true);

        for ($index = 1; $index <= $count; $index++) {
            $document = $this->document($tenantId, sprintf('FT-2026/%05d', $index));
            $receipt = null;

            while ($receipt === null) {
                try {
                    $receipt = $this->reporter()->submit($document);
                } catch (TaxReportNotSent) {
                    $throttled++;
                    usleep(50_000);
                }
            }

            $outcome = null;

            while ($outcome === null) {
                try {
                    $outcome = $this->reporter()->check($receipt);
                } catch (TaxReportNotSent) {
                    $throttled++;
                    usleep(50_000);
                }
            }
        }

        $elapsed = microtime(true) - $from;
        $this->record(['scenario' => 'rate_limit_ceiling', 'limit_per_second' => 10, 'documents' => $count, 'elapsed_s' => round($elapsed, 2), 'documents_per_s' => round($count / $elapsed, 2), 'throttled_attempts' => $throttled]);
        $this->assertLessThanOrEqual(11.0, $count / $elapsed);
    }

    public function test_one_worker_with_the_measured_nav_latencies(): void
    {
        config(['invoicing-hu.nav.requests_per_second' => 0]);
        [$tenantId, $fake] = $this->reportingTenant();
        $fake->beforeResponse = function () use ($fake): void {
            $last = end($fake->requests);
            $operation = $last === false ? '' : $last['operation'];
            usleep((self::LATENCY_MS[$operation] ?? 0) * 1000);
        };
        $count = $this->intFromEnvironment('FT_LOAD_LATENCY_DOCUMENTS', 10);
        $from = microtime(true);

        for ($index = 1; $index <= $count; $index++) {
            $receipt = $this->reporter()->submit($this->document($tenantId, sprintf('FT-2026/%05d', $index)));
            $this->reporter()->check($receipt);
        }

        $elapsed = microtime(true) - $from;
        $this->record(['scenario' => 'one_worker_with_latency', 'latency_ms' => self::LATENCY_MS, 'documents' => $count, 'elapsed_s' => round($elapsed, 2), 'documents_per_s' => round($count / $elapsed, 2)]);
        $this->assertCount(3 * $count, $fake->requests);
    }

    public function test_a_batched_manage_invoice_request_of_one_hundred_documents(): void
    {
        $fake = FakeNavOnlineInvoice::register(['techuser' => $this->navAccount]);
        $credentials = new NavTechnicalUserCredentials($this->navValues());
        $client = $this->app->make(NavClient::class);
        $builder = $this->app->make(InvoiceDataBuilder::class);
        $lines = $this->intFromEnvironment('FT_LOAD_BATCH_LINES', 20);
        $size = $this->intFromEnvironment('FT_LOAD_BATCH_SIZE', 100);
        $built = microtime(true);
        $operations = [];

        for ($index = 1; $index <= $size; $index++) {
            $operations[] = new NavInvoiceOperation(NavInvoiceOperation::CREATE, $builder->build($this->largeDraft($lines), sprintf('FT-2026/%05d', $index)));
        }

        $buildMs = (int) round((microtime(true) - $built) * 1000);
        $token = $client->tokenExchange(NavEnvironment::Test, $credentials)->token;
        $this->assertNotNull($token);
        $from = microtime(true);
        $transaction = $client->manageInvoice(NavEnvironment::Test, $credentials, $token, $operations, NavRequestSigner::requestId());
        $manageMs = (int) round((microtime(true) - $from) * 1000);
        $this->assertSame(NavCallOutcome::Ok, $transaction->call->outcome);
        $this->assertNotNull($transaction->transactionId);
        $status = $client->queryTransactionStatus(NavEnvironment::Test, $credentials, (string) $transaction->transactionId);
        $requestBytes = strlen($fake->requests[array_key_last($fake->requests) - 1]['body']);
        $this->assertCount($size, array_values($fake->transactions)[0]['items']);
        $this->record([
            'scenario' => 'batched_manage_invoice',
            'documents' => $size,
            'lines_per_document' => $lines,
            'xml_build_ms' => $buildMs,
            'manage_invoice_client_ms' => $manageMs,
            'request_bytes' => $requestBytes,
            'timeout_seconds' => NavClient::timeoutFor($requestBytes),
            'status_results' => count($status->results),
        ]);
    }

    private function largeDraft(int $lines): DocumentDraft
    {
        $rows = [];

        for ($number = 1; $number <= $lines; $number++) {
            $rows[] = new InvoiceLineData($number, 'Tétel '.$number, '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard);
        }

        return $this->draft([
            'lines' => $rows,
            'netTotal' => 1000 * $lines,
            'vatTotal' => 270 * $lines,
            'grossTotal' => 1270 * $lines,
            'vatSummary' => [new VatSummaryLine(2700, 'standard', 1000 * $lines, 270 * $lines, 1270 * $lines)],
        ]);
    }

    /**
     * @return array{0: int, 1: FakeNavOnlineInvoice}
     */
    private function reportingTenant(): array
    {
        [$tenantId] = $this->navTenant();
        $fake = $this->fakeNav();
        Storage::fake('s3');
        Cache::flush();
        $this->app->make(NavTechnicalUserSettingsDirectory::class)->save($this->navValues(), NavEnvironment::Test);

        return [$tenantId, $fake];
    }

    private function document(int $tenantId, string $number): IssuedDocumentData
    {
        return new IssuedDocumentData(
            $this->draft(['tenantId' => $tenantId]),
            $number,
            CarbonImmutable::parse('2026-12-14'),
            '1.0.0',
            hash('sha256', 'payload'),
            null,
            hash('sha256', 'pdf'),
            hash('sha3-512', 'pdf'),
        );
    }

    private function reporter(): NavInvoiceReporter
    {
        $this->app->forgetInstance(NavInvoiceReporter::class);

        return $this->app->make(NavInvoiceReporter::class);
    }

    /**
     * @param  list<int>  $values
     * @return array{n: int, p50: int, p95: int, max: int}
     */
    private function percentiles(array $values): array
    {
        sort($values);
        $count = count($values);

        return ['n' => $count, 'p50' => $values[(int) floor(($count - 1) * 0.5)], 'p95' => $values[(int) ceil(($count - 1) * 0.95)], 'max' => $values[$count - 1]];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function record(array $report): void
    {
        $line = json_encode($report, JSON_THROW_ON_ERROR);
        fwrite(STDERR, "\nLOAD ".$line."\n");
        $path = getenv('FT_LOAD_REPORT');

        if (is_string($path) && $path !== '') {
            file_put_contents($path, $line."\n", FILE_APPEND);
        }
    }

    private function intFromEnvironment(string $name, int $default): int
    {
        $value = getenv($name);

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : $default;
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Load;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Console\CompleteOwnPdfs;
use FountainTrade\InvoicingOwn\Console\VerifyOwnDocuments;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('load')]
final class OwnInvoicerLoadTest extends TestCase
{
    use DatabaseTruncation;
    use PreparesOwnInvoicer;

    /**
     * @var list<int>
     */
    private array $tenantIds = [];

    protected function setUp(): void
    {
        if (getenv('FT_LOAD') !== '1') {
            $this->markTestSkipped('The own invoicer load measurement runs only with FT_LOAD=1.');
        }

        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) || ! function_exists('proc_open')) {
            $this->markTestSkipped('The load measurement needs MariaDB and proc_open.');
        }

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');
    }

    protected function tearDown(): void
    {
        if (getenv('FT_LOAD') === '1') {
            Storage::purge('s3');

            foreach ($this->tenantIds as $tenantId) {
                Storage::disk('s3')->deleteDirectory('tenants/'.$tenantId);
            }

            $this->truncateDatabaseTables();
            Artisan::call('ft:permissions:sync');
            Artisan::call('ft:plans:seed');
        }

        parent::tearDown();
    }

    public function test_many_tenants_issue_in_parallel_without_waiting_for_each_other(): void
    {
        $tenants = $this->intFromEnvironment('FT_LOAD_TENANTS', 6);
        $perProcess = $this->intFromEnvironment('FT_LOAD_COUNT', 20);
        $lines = $this->intFromEnvironment('FT_LOAD_LINES', 20);
        $assignments = [];

        for ($index = 0; $index < $tenants; $index++) {
            $assignments[] = $this->hungarianTenant();
        }

        $report = $this->measure('many_tenants', $assignments, $perProcess, $lines);

        $this->assertGaplessPerTenant($report['tenants'], $perProcess);
        $this->record($report);
    }

    public function test_one_tenant_serialises_its_parallel_issuing_on_the_series_lock(): void
    {
        $processes = $this->intFromEnvironment('FT_LOAD_PROCESSES', 4);
        $perProcess = $this->intFromEnvironment('FT_LOAD_COUNT', 20);
        $lines = $this->intFromEnvironment('FT_LOAD_LINES', 20);
        $tenant = $this->hungarianTenant();

        $report = $this->measure('one_tenant', array_fill(0, $processes, $tenant), $perProcess, $lines);

        $this->assertGaplessPerTenant([$tenant[0]], $perProcess * $processes);
        $this->record($report);
    }

    public function test_a_large_document_stays_inside_the_time_and_memory_goals(): void
    {
        $lines = $this->intFromEnvironment('FT_LOAD_LARGE_LINES', 200);
        $tenant = $this->hungarianTenant();

        $report = $this->measure('large_document', [$tenant], 6, $lines);

        $this->assertGaplessPerTenant([$tenant[0]], 6);
        $this->record($report);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function hungarianTenant(): array
    {
        $profile = $this->app->make('invoicing-hu.profile');
        $this->assertInstanceOf(InvoiceCountryProfile::class, $profile);
        [$tenantId, $owner] = $this->readyTenant(null, [$profile], false);
        $this->enableFeature('invoicing-hu.profile', FeatureScope::tenant($tenantId));
        $this->activate($tenantId, $owner);
        $this->tenantIds[] = $tenantId;

        return [$tenantId, $owner->id];
    }

    private function activate(int $tenantId, User $owner): void
    {
        $this->actAsTenant($tenantId);
        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);
        $this->app->make(OwnSeriesManager::class)->openSeries($owner->id, 'FT', null, (int) CarbonImmutable::now('Europe/Budapest')->format('Y'), null);
    }

    /**
     * @param  list<array{0: int, 1: int}>  $assignments
     * @return array{scenario: string, lines: int, processes: int, documents: int, elapsed_s: float, throughput_per_s: float, warm: array<string, array{n: int, p50: int, p95: int, max: int}>, cold_first_ms: array{n: int, p50: int, p95: int, max: int}, peak_memory_mb: float, pdf_completion_failures: int, pdf_failure_samples: list<string>, tenants: list<int>}
     */
    private function measure(string $scenario, array $assignments, int $perProcess, int $lines): array
    {
        Storage::purge('s3');
        $gate = tempnam(sys_get_temp_dir(), 'own-load-');
        $this->assertIsString($gate);
        unlink($gate);
        $processes = [];

        foreach ($assignments as $position => [$tenantId, $actorId]) {
            $processes[] = $this->start($tenantId, $actorId, $gate, $perProcess, $lines, $scenario.'-'.$position);
        }

        foreach ($processes as $process) {
            $this->assertSame("ready\n", fgets($process['pipes'][1]));
        }

        $from = microtime(true);
        touch($gate);
        $results = array_map(fn (array $process): array => $this->finish($process), $processes);
        $elapsed = microtime(true) - $from;
        @unlink($gate);
        $issue = [];
        $pdf = [];
        $render = [];
        $total = [];
        $cold = [];
        $peak = 0.0;
        $pdfFailures = [];

        foreach ($results as $result) {
            $this->assertSame(0, $result['exit'], 'A worker failed: '.$result['error']);
            $decoded = json_decode(trim($result['output']), true, 8, JSON_THROW_ON_ERROR);
            $this->assertIsArray($decoded);

            foreach ($decoded['issue_ms'] as $position => $milliseconds) {
                $sum = $milliseconds + $decoded['pdf_ms'][$position];

                if ($position === 0) {
                    $cold[] = $sum;

                    continue;
                }

                $issue[] = $milliseconds;
                $pdf[] = $decoded['pdf_ms'][$position];
                $render[] = $decoded['render_ms'][$position] ?? 0;
                $total[] = $sum;
            }

            $peak = max($peak, (float) $decoded['peak_memory_mb']);
            $pdfFailures = [...$pdfFailures, ...$decoded['pdf_failures']];
        }

        $documents = count($total) + count($cold);

        return [
            'scenario' => $scenario,
            'lines' => $lines,
            'processes' => count($processes),
            'documents' => $documents,
            'elapsed_s' => round($elapsed, 2),
            'throughput_per_s' => round($documents / max($elapsed, 0.001), 2),
            'warm' => ['issue' => $this->percentiles($issue), 'pdf_complete' => $this->percentiles($pdf), 'render' => $this->percentiles($render), 'total' => $this->percentiles($total)],
            'cold_first_ms' => $this->percentiles($cold),
            'peak_memory_mb' => $peak,
            'pdf_completion_failures' => count($pdfFailures),
            'pdf_failure_samples' => array_slice(array_values(array_unique($pdfFailures)), 0, 3),
            'tenants' => array_values(array_unique(array_map(static fn (array $assignment): int => $assignment[0], $assignments))),
        ];
    }

    /**
     * @param  list<int>  $values
     * @return array{n: int, p50: int, p95: int, max: int}
     */
    private function percentiles(array $values): array
    {
        sort($values);
        $count = count($values);

        if ($count === 0) {
            return ['n' => 0, 'p50' => 0, 'p95' => 0, 'max' => 0];
        }

        return ['n' => $count, 'p50' => $values[(int) floor(($count - 1) * 0.5)], 'p95' => $values[(int) ceil(($count - 1) * 0.95)], 'max' => $values[$count - 1]];
    }

    /**
     * @param  list<int>  $tenantIds
     */
    private function assertGaplessPerTenant(array $tenantIds, int $expected): void
    {
        foreach ($tenantIds as $tenantId) {
            $sequences = OwnDocument::withoutTenantScope()->where('tenant_id', $tenantId)->orderBy('sequence_number')->pluck('sequence_number')->all();
            $this->assertSame(range(1, $expected), $sequences, 'Tenant '.$tenantId.' has a gap or a duplicate.');
            config(['invoicing-own.pdf.pending_min_age_seconds' => 0]);
            $this->assertSame(0, Artisan::call(CompleteOwnPdfs::NAME, ['--tenant' => (string) $tenantId, '--limit' => '500']), 'The PDF completion command failed: '.Artisan::output());
            $this->assertSame($expected, DB::table('invoicing_own_document_files')->where('tenant_id', $tenantId)->count(), 'Tenant '.$tenantId.' has a document without a PDF after the completion command.');
            $exit = Artisan::call(VerifyOwnDocuments::NAME, ['--tenant' => (string) $tenantId]);
            $this->assertSame(0, $exit, 'Tenant '.$tenantId.' failed the verification: '.Artisan::output());
        }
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

    /**
     * @return array{handle: resource, pipes: array<int, resource>}
     */
    private function start(int $tenantId, int $actorId, string $gate, int $count, int $lines, string $label): array
    {
        $environment = array_merge(getenv(), ['APP_ENV' => 'testing', 'INVOICING_HU_PROFILE_ENABLED' => 'true']);
        $handle = proc_open(
            [PHP_BINARY, dirname(__DIR__).'/Support/load_issue.php', (string) $tenantId, (string) $actorId, $gate, (string) $count, (string) $lines, $label],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $environment,
        );
        $this->assertIsResource($handle);

        return ['handle' => $handle, 'pipes' => $pipes];
    }

    /**
     * @param  array{handle: resource, pipes: array<int, resource>}  $process
     * @return array{exit: int, output: string, error: string}
     */
    private function finish(array $process): array
    {
        $output = (string) stream_get_contents($process['pipes'][1]);
        $error = (string) stream_get_contents($process['pipes'][2]);
        fclose($process['pipes'][1]);
        fclose($process['pipes'][2]);

        return ['exit' => proc_close($process['handle']), 'output' => $output, 'error' => $error];
    }
}

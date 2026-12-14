<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\InvoicingOwn\Console\VerifyOwnDocuments;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnDocumentConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use PreparesOwnInvoicer;

    private const int PER_PROCESS = 50;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('The concurrency test needs a MariaDB or MySQL server.');
        }

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('The concurrency test needs proc_open.');
        }

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');
    }

    protected function tearDown(): void
    {
        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_two_separate_processes_issuing_fifty_documents_each_get_gapless_unique_numbers(): void
    {
        [$tenantId] = $this->readyTenant();
        $invoiceIds = [];

        for ($index = 0; $index < self::PER_PROCESS * 2; $index++) {
            $invoiceIds[] = $this->insertInvoiceRow($tenantId, 'seed-'.$index);
        }

        $gate = tempnam(sys_get_temp_dir(), 'own-gate-');
        $this->assertIsString($gate);
        unlink($gate);

        $processes = [];

        foreach ([0 => 'a', 1 => 'b'] as $offset => $label) {
            $chunk = array_slice($invoiceIds, $offset * self::PER_PROCESS, self::PER_PROCESS);
            $processes[$label] = $this->start((string) $tenantId, $gate, implode(',', $chunk), $label);
        }

        foreach ($processes as $process) {
            $this->assertSame("ready\n", fgets($process['pipes'][1]));
        }

        touch($gate);
        $results = array_map(fn (array $process): array => $this->finish($process), $processes);
        @unlink($gate);

        foreach ($results as $label => $result) {
            $this->assertSame(0, $result['exit'], 'Process '.$label.' failed: '.$result['error']);
            $this->assertSame('issued '.self::PER_PROCESS, trim($result['output']));
        }

        $sequences = OwnDocument::withoutTenantScope()->orderBy('sequence_number')->pluck('sequence_number')->all();
        $this->assertSame(range(1, self::PER_PROCESS * 2), $sequences);
        $this->assertSame(self::PER_PROCESS * 2, OwnDocument::withoutTenantScope()->distinct()->count('document_number'));
        $this->assertSame(self::PER_PROCESS * 2 + 1, $this->openSeriesRow()->next_sequence);
        $this->assertSame(0, Artisan::call(VerifyOwnDocuments::NAME));
    }

    /**
     * @return array{handle: resource, pipes: array<int, resource>}
     */
    private function start(string $tenantId, string $gate, string $invoiceIds, string $label): array
    {
        $environment = array_merge(getenv(), ['APP_ENV' => 'testing']);
        $handle = proc_open(
            [PHP_BINARY, __DIR__.'/Support/write_documents.php', $tenantId, $gate, $invoiceIds, $label],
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

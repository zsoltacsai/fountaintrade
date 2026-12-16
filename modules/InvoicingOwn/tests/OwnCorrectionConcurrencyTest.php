<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\InvoicingOwn\Console\VerifyOwnDocuments;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnCorrectionConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use PreparesOwnInvoicer;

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

    public function test_two_processes_cancelling_the_same_invoice_produce_exactly_one_storno(): void
    {
        [$tenantId] = $this->readyTenant();
        $originalInvoiceId = $this->insertInvoiceRow($tenantId, 'race-original');
        $this->app->make(OwnInvoiceProvider::class)->issue(
            $this->invoiceData(id: $originalInvoiceId, tenantId: $tenantId),
            new InvoiceProviderCredentials('own', []),
            'race-original',
        );
        $stornoInvoices = ['a' => $this->insertInvoiceRow($tenantId, 'race-a'), 'b' => $this->insertInvoiceRow($tenantId, 'race-b')];

        $gate = tempnam(sys_get_temp_dir(), 'own-storno-gate-');
        $this->assertIsString($gate);
        unlink($gate);

        $processes = [];

        foreach ($stornoInvoices as $label => $stornoInvoiceId) {
            $processes[$label] = $this->start((string) $tenantId, $gate, (string) $originalInvoiceId, (string) $stornoInvoiceId, $label);
        }

        foreach ($processes as $process) {
            $this->assertSame("ready\n", fgets($process['pipes'][1]));
        }

        touch($gate);
        $results = array_map(fn (array $process): array => $this->finish($process), $processes);
        @unlink($gate);

        $outputs = [];

        foreach ($results as $label => $result) {
            $this->assertSame(0, $result['exit'], 'Process '.$label.' failed: '.$result['error']);
            $outputs[] = trim($result['output']);
        }

        sort($outputs);
        $this->assertSame(['issued', 'refused already_cancelled'], $outputs);
        $this->assertSame(1, OwnDocument::withoutTenantScope()->where('type', 'storno')->count());
        $this->assertSame(2, OwnDocument::withoutTenantScope()->count());
        $this->assertSame(3, $this->openSeriesRow()->next_sequence);
        $this->assertSame(0, Artisan::call(VerifyOwnDocuments::NAME, ['--skip-pdf' => true]));
    }

    /**
     * @return array{handle: resource, pipes: array<int, resource>}
     */
    private function start(string $tenantId, string $gate, string $originalInvoiceId, string $stornoInvoiceId, string $label): array
    {
        $handle = proc_open(
            [PHP_BINARY, __DIR__.'/Support/storno_race.php', $tenantId, $gate, $originalInvoiceId, $stornoInvoiceId, $label],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['APP_ENV' => 'testing']),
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

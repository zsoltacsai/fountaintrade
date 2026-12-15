<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnDocumentFile;
use FountainTrade\InvoicingOwn\Pdf\DompdfRenderer;
use FountainTrade\InvoicingOwn\Pdf\OwnPdfStaging;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderer;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use FountainTrade\InvoicingOwn\Tests\Fakes\SpyPdfRenderer;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('s3')]
final class OwnPdfConcurrencyTest extends TestCase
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
        Storage::purge('s3');
        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_two_parallel_completions_leave_one_file_row_and_one_stored_object(): void
    {
        [$tenantId] = $this->readyTenant();
        Storage::purge('s3');
        $disk = Storage::disk('s3');
        $this->assertInstanceOf(AwsS3V3Adapter::class, $disk);
        $bucket = (string) config('filesystems.disks.s3.bucket');
        $client = $disk->getClient();

        if (! $client->doesBucketExistV2($bucket)) {
            $client->createBucket(['Bucket' => $bucket]);
            $client->waitUntil('BucketExists', ['Bucket' => $bucket]);
        }

        $this->app->instance(PdfRenderer::class, new SpyPdfRenderer(failing: true));
        $this->app->forgetInstance(OwnInvoiceProvider::class);
        $invoiceId = $this->insertInvoiceRow($tenantId, 'parallel-pdf');
        $prefix = sprintf('tenants/%d/invoices/%d', $tenantId, $invoiceId);
        Storage::disk('s3')->deleteDirectory($prefix);

        $this->app->make(OwnInvoiceProvider::class)->issue($this->invoiceData(id: $invoiceId, tenantId: $tenantId), new InvoiceProviderCredentials('own', []), 'parallel-pdf');

        $document = OwnDocument::query()->sole();
        $gate = tempnam(sys_get_temp_dir(), 'own-pdf-gate-');
        $this->assertIsString($gate);
        unlink($gate);

        $processes = [];

        foreach (['a', 'b'] as $label) {
            $processes[$label] = $this->start((string) $tenantId, $gate, (string) $document->id);
        }

        foreach ($processes as $process) {
            $this->assertSame("ready\n", fgets($process['pipes'][1]));
        }

        touch($gate);
        $results = array_map(fn (array $process): array => $this->finish($process), $processes);
        @unlink($gate);

        foreach ($results as $label => $result) {
            $this->assertSame(0, $result['exit'], 'Process '.$label.' failed: '.$result['error']);
        }

        $outcomes = array_map(static fn (array $result): string => trim($result['output']), $results);
        sort($outcomes);
        $this->assertSame(['already_stored', 'stored'], $outcomes);
        $this->assertSame(1, OwnDocumentFile::withoutTenantScope()->count());
        $this->assertCount(1, Storage::disk('s3')->allFiles($prefix));

        $renderer = new DompdfRenderer;
        $this->assertFalse(Storage::disk('s3')->exists($this->app->make(OwnPdfStaging::class)->path($document, $renderer->name(), $renderer->version())));
    }

    /**
     * @return array{handle: resource, pipes: array<int, resource>}
     */
    private function start(string $tenantId, string $gate, string $documentId): array
    {
        $handle = proc_open(
            [PHP_BINARY, __DIR__.'/Support/complete_pdf.php', $tenantId, $gate, $documentId],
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

<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;
use FountainTrade\ReceiptData\Services\BudapestCalendarDay;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Services\NavVatCategoryMappings;
use FountainTrade\ReceiptData\Services\ReceiptDataCredentials;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionService;
use FountainTrade\ReceiptData\Tests\Concerns\InteractsWithReceiptDataTenants;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\SeedsCoreVatReferenceData;
use Tests\TestCase;

final class ReceiptSubmissionRaceTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithReceiptDataTenants;
    use SeedsCoreVatReferenceData;

    private const string DAY = '2026-12-01';

    private int $tenantId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The race test needs a real MariaDB server.');
        }

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('The race test needs proc_open.');
        }

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        $setting = DB::selectOne('SELECT @@innodb_snapshot_isolation AS enabled');
        $this->assertNotNull($setting, 'The innodb_snapshot_isolation variable must exist.');
        $this->assertSame(1, (int) $setting->enabled, 'The race test must run with snapshot isolation enabled.');

        $this->enableFeature('receipt-data.enyugta');
        $this->enableFeature('receipt-data.enyugta-submission');
        $this->seedCoreVatReferenceData();
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $locationId = (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $this->tenantId,
            'code' => 'LOC-'.bin2hex(random_bytes(3)),
            'name' => 'Main location',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $rate = $this->app->make(VatRateResolver::class)->resolve('HU', 'standard', BudapestCalendarDay::of(now()));
        $this->assertTrue($this->app->make(NavVatCategoryMappings::class)->save($this->tenantId, $rate, 'A', CarbonImmutable::parse('2020-01-01', 'Europe/Budapest'), null));
        $this->app->make(NavTechnicalUserSettingsDirectory::class)->save([
            'login' => 'sandbox-user',
            'tax_number' => '12345678-1-42',
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => '1234567890123456',
        ]);

        $this->travelTo(CarbonImmutable::parse(self::DAY.' 10:00:00', 'Europe/Budapest'));
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'location_id' => $locationId,
            'customer_id' => null,
            'payment_method' => 'card',
            'cash_received' => null,
            'note' => null,
            'lines' => [['product_sku' => null, 'description' => 'Manual line', 'quantity' => '1', 'unit_price' => '100', 'vat_rate_code' => 'standard']],
        ])->assertCreated();
        $this->travelBack();
    }

    protected function tearDown(): void
    {
        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_two_workers_claiming_the_same_submission_send_exactly_one_nav_request(): void
    {
        $id = $this->queuedSubmission();

        $results = $this->race([['run', (string) $id], ['run', (string) $id], ['run', (string) $id]]);

        $this->assertSame(1, array_sum(array_map(static fn (string $line): int => (int) substr($line, 5), $results)));
        $row = DB::table('receipt_data_submissions')->where('id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame('submitted', $row->status);
        $this->assertSame(1, (int) $row->attempts);
    }

    public function test_parallel_submissions_of_a_day_without_a_row_create_exactly_one_row(): void
    {
        $results = $this->race([['submit', self::DAY], ['submit', self::DAY], ['submit', self::DAY]]);

        $this->assertSame(['queued', 'queued', 'queued'], $results);
        $this->assertSame(1, DB::table('receipt_data_submissions')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_a_production_submission_started_while_a_sandbox_attempt_runs_is_blocked_and_the_attempt_result_survives(): void
    {
        $id = $this->queuedSubmission();
        $marker = sys_get_temp_dir().'/receipt-race-marker-'.bin2hex(random_bytes(4));
        $gate = sys_get_temp_dir().'/receipt-race-gate-'.bin2hex(random_bytes(4));
        $process = $this->start(['run', (string) $id], $gate, $marker, 3_000_000);
        $this->assertSame("ready\n", fgets($process['pipes'][1]));
        touch($gate);

        $deadline = microtime(true) + 20;

        while (! is_file($marker) && microtime(true) < $deadline) {
            usleep(20_000);
        }

        $this->assertFileExists($marker, 'The sandbox attempt did not reach the NAV request.');

        config(['receipt-data.production_enabled' => true, 'receipt-data.pos_cash_rounding_ready' => true]);
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);
        DB::table('receipt_data_production_approvals')->insert(['tenant_id' => $this->tenantId, 'approved_at' => now(), 'confirmed_with' => 'tax_number', 'created_at' => now(), 'updated_at' => now()]);
        $this->app->make(ReceiptDataCredentials::class)->saveProduction([
            'login' => 'production-user',
            'tax_number' => '12345678-1-42',
            'password' => 'production-password',
            'signing_key' => 'production-signing-key',
            'exchange_key' => 'abcdefghijklmnop',
        ]);
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        try {
            $this->app->make(ReceiptSubmissionService::class)->submitAsSystem(CarbonImmutable::parse(self::DAY, 'Europe/Budapest'));
            $this->fail('The environment switch must be blocked while the sandbox attempt runs.');
        } catch (ReceiptSubmissionBlocked $blocked) {
            $this->assertSame(['submission_in_progress'], $blocked->requirements);
        }

        $this->finish($process);
        @unlink($marker);
        @unlink($gate);

        $row = DB::table('receipt_data_submissions')->where('id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame('sandbox', $row->environment);
        $this->assertSame('submitted', $row->status);
        $this->assertSame('12345678_20261201_5', $row->nav_receipt_id);
    }

    private function queuedSubmission(): int
    {
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->app->make(ReceiptSubmissionService::class)->submitAsSystem(CarbonImmutable::parse(self::DAY, 'Europe/Budapest'));
        $this->travelBack();

        return (int) ReceiptSubmission::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->value('id');
    }

    /**
     * @param  list<array{0: string, 1: string}>  $workers
     * @return list<string>
     */
    private function race(array $workers): array
    {
        $gate = sys_get_temp_dir().'/receipt-race-gate-'.bin2hex(random_bytes(4));
        $processes = [];

        foreach ($workers as $worker) {
            $processes[] = $this->start($worker, $gate, '0', 0);
        }

        foreach ($processes as $process) {
            $this->assertSame("ready\n", fgets($process['pipes'][1]));
        }

        touch($gate);
        $results = [];

        foreach ($processes as $process) {
            $results[] = $this->finish($process);
        }

        @unlink($gate);
        sort($results);

        return $results;
    }

    /**
     * @param  array{0: string, 1: string}  $worker
     * @return array{handle: resource, pipes: array<int, resource>}
     */
    private function start(array $worker, string $gate, string $marker, int $holdMicroseconds): array
    {
        $handle = proc_open(
            [PHP_BINARY, __DIR__.'/Support/submission_worker.php', $worker[0], (string) $this->tenantId, $gate, $worker[1], $marker, (string) $holdMicroseconds],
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
     */
    private function finish(array $process): string
    {
        $output = trim((string) stream_get_contents($process['pipes'][1]));
        $error = (string) stream_get_contents($process['pipes'][2]);
        fclose($process['pipes'][1]);
        fclose($process['pipes'][2]);
        $this->assertSame(0, proc_close($process['handle']), 'A worker failed: '.$error);
        $this->assertStringNotContainsString('error:', $output, 'A worker raised an exception: '.$error);

        return $output;
    }
}

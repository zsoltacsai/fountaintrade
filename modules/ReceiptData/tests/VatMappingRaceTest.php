<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use FountainTrade\ReceiptData\Tests\Concerns\InteractsWithReceiptDataTenants;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsCoreVatReferenceData;
use Tests\TestCase;

final class VatMappingRaceTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithReceiptDataTenants;
    use SeedsCoreVatReferenceData;

    private const int TENANTS = 10;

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
    }

    protected function tearDown(): void
    {
        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_parallel_saves_with_the_same_key_all_succeed_and_leave_one_row_per_tenant(): void
    {
        $tenantIds = $this->preparedTenants();

        $results = $this->race($tenantIds, [['27%', '2022-01-01'], ['27%', '2022-01-01'], ['27%', '2022-01-01']]);

        $this->assertSame(array_fill(0, self::TENANTS * 3, 'saved'), $results);

        foreach ($tenantIds as $tenantId) {
            $this->assertSame(1, DB::table('receipt_data_nav_vat_category_mappings')->where('tenant_id', $tenantId)->count());
        }
    }

    public function test_parallel_saves_with_overlapping_periods_leave_exactly_one_mapping_per_tenant(): void
    {
        $tenantIds = $this->preparedTenants();

        $results = $this->race($tenantIds, [['27%', '2022-01-01'], ['27%', '2023-01-01'], ['27%', '2024-01-01']]);

        $this->assertSame(array_fill(0, self::TENANTS * 3, 'saved'), $results);

        foreach ($tenantIds as $tenantId) {
            $rows = DB::table('receipt_data_nav_vat_category_mappings')->where('tenant_id', $tenantId)->get();
            $this->assertCount(1, $rows);
            $this->assertNotNull($rows->first());
        }
    }

    /**
     * @return list<int>
     */
    private function preparedTenants(): array
    {
        $this->seedCoreVatReferenceData();
        $tenantIds = [];

        for ($index = 0; $index < self::TENANTS; $index++) {
            [$tenantId] = $this->tenantWithMember();
            $tenantIds[] = $tenantId;
        }

        return $tenantIds;
    }

    /**
     * @param  list<int>  $tenantIds
     * @param  list<array{0: string, 1: string}>  $saves
     * @return list<string>
     */
    private function race(array $tenantIds, array $saves): array
    {
        $gateDirectory = sys_get_temp_dir().'/vat-mapping-gate-'.bin2hex(random_bytes(4));
        $this->assertTrue(mkdir($gateDirectory));

        $processes = [];

        foreach ($saves as [$category, $navValidFrom]) {
            $handle = proc_open(
                [PHP_BINARY, __DIR__.'/Support/save_mapping.php', implode(',', $tenantIds), $gateDirectory, $category, $navValidFrom],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                null,
                array_merge(getenv(), ['APP_ENV' => 'testing']),
            );
            $this->assertIsResource($handle);
            $processes[] = ['handle' => $handle, 'pipes' => $pipes];
        }

        foreach ($processes as $process) {
            $this->assertSame("ready\n", fgets($process['pipes'][1]));
        }

        foreach ($tenantIds as $tenantId) {
            touch($gateDirectory.'/'.$tenantId);
        }

        $results = [];

        foreach ($processes as $process) {
            $output = (string) stream_get_contents($process['pipes'][1]);
            $error = (string) stream_get_contents($process['pipes'][2]);
            fclose($process['pipes'][1]);
            fclose($process['pipes'][2]);
            $this->assertSame(0, proc_close($process['handle']), 'A save process failed: '.$error);

            foreach (array_filter(explode("\n", $output)) as $line) {
                $results[] = substr($line, (int) strpos($line, ':') + 1);
            }

            if ($error !== '') {
                fwrite(STDERR, $error);
            }
        }

        array_map(unlink(...), glob($gateDirectory.'/*') ?: []);
        rmdir($gateDirectory);

        return $results;
    }
}

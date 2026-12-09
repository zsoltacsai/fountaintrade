<?php

declare(strict_types=1);

namespace LoadTest\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LoadTest\Data\DataGenerator;
use LoadTest\Data\GenerationOptions;
use LoadTest\LoadTestServiceProvider;
use Tests\TestCase;

abstract class LoadTestCase extends TestCase
{
    protected const string LAST_DAY = '2026-11-10';

    private static bool $prepared = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The load-test generator needs MariaDB (sequence engine).');
        }

        $this->app->register(LoadTestServiceProvider::class);

        if (! self::$prepared || ! Schema::hasTable('lt_tenants')) {
            $this->prepareDataSet();
            self::$prepared = true;
        }

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    private function prepareDataSet(): void
    {
        $migration = require dirname(__DIR__).'/database/migrations/2026_11_28_000000_create_load_test_tables.php';
        $this->assertInstanceOf(Migration::class, $migration);
        $migration->down();
        $migration->up();

        (new DataGenerator(DB::connection()))->generate(self::generationOptions(), function (string $phase, float $seconds): void {});
    }

    protected static function generationOptions(): GenerationOptions
    {
        return new GenerationOptions(
            tenants: 20,
            days: 2,
            lastDay: CarbonImmutable::parse(self::LAST_DAY),
            salesFactor: 0.05,
            productsFactor: 0.01,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function tenantHeader(int $tenantId): array
    {
        return ['X-Loadtest-Tenant' => (string) $tenantId, 'Accept' => 'application/json'];
    }
}

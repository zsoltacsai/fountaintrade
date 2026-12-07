<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TenantIndexesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_tenant_scoped_table_has_an_index_starting_with_tenant_id(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('The index layout is checked on MariaDB.');
        }

        $schema = DB::connection()->getDatabaseName();

        $tables = collect(DB::select(
            'select distinct table_name as name from information_schema.columns where table_schema = ? and column_name = ?',
            [$schema, 'tenant_id'],
        ))->pluck('name')->map(fn (mixed $name): string => (string) $name)->sort()->values();

        $this->assertNotEmpty($tables->all());

        $leading = collect(DB::select(
            'select distinct table_name as name from information_schema.statistics where table_schema = ? and column_name = ? and seq_in_index = 1',
            [$schema, 'tenant_id'],
        ))->pluck('name')->map(fn (mixed $name): string => (string) $name)->all();

        $missing = $tables
            ->reject(fn (string $table): bool => in_array($table, $leading, true))
            ->values()
            ->all();

        $this->assertSame([], $missing, 'Tables with a tenant_id column and no index that starts with tenant_id.');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Health;

use App\Health\Checks\DatabaseCheck;
use App\Health\Checks\MigrationsCheck;
use App\Health\Checks\QueueCheck;
use App\Health\Checks\RedisCheck;
use App\Health\Checks\StorageCheck;
use App\Health\ReadinessProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ReadinessChecksTest extends TestCase
{
    use RefreshDatabase;

    private ?string $migrationDirectory = null;

    protected function tearDown(): void
    {
        if ($this->migrationDirectory !== null) {
            File::deleteDirectory($this->migrationDirectory);
        }

        parent::tearDown();
    }

    public function test_the_probe_runs_the_five_checks_in_order(): void
    {
        $this->assertSame(
            ['database', 'redis', 'storage', 'migrations', 'queue'],
            array_keys($this->app->make(ReadinessProbe::class)->run()),
        );
    }

    public function test_the_database_check_passes_on_a_reachable_database(): void
    {
        $this->assertTrue($this->app->make(DatabaseCheck::class)->check());
    }

    public function test_the_migrations_check_passes_when_nothing_is_pending(): void
    {
        $this->assertTrue($this->app->make(MigrationsCheck::class)->check());
    }

    public function test_the_migrations_check_fails_when_a_migration_is_pending(): void
    {
        $this->migrationDirectory = storage_path('framework/testing/migrations-'.Str::random(8));
        File::ensureDirectoryExists($this->migrationDirectory);
        File::put(
            $this->migrationDirectory.'/2099_01_01_000000_pending_health_test.php',
            "<?php\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration\n{\n    public function up(): void {}\n};\n",
        );
        $this->app->make('migrator')->path($this->migrationDirectory);

        $this->assertFalse($this->app->make(MigrationsCheck::class)->check());
    }

    public function test_the_storage_check_writes_reads_and_removes_a_probe_object(): void
    {
        Storage::fake('local');
        config(['health.storage_disk' => 'local', 'filesystems.disks.local.root' => Storage::disk('local')->path('')]);

        $this->assertTrue($this->app->make(StorageCheck::class)->check());
        $this->assertSame([], Storage::disk('local')->allFiles('health'));
    }

    public function test_the_redis_check_fails_when_redis_is_unreachable(): void
    {
        config(['database.redis.default.host' => '127.0.0.1', 'database.redis.default.port' => 1]);
        $this->app->forgetInstance('redis');

        $probe = new ReadinessProbe([$this->app->make(RedisCheck::class)]);

        $this->assertSame(['redis' => false], $probe->run());
    }

    public function test_the_queue_check_passes_on_a_reachable_queue(): void
    {
        $this->assertTrue($this->app->make(QueueCheck::class)->check());
    }
}

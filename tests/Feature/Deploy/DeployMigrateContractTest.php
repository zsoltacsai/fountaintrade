<?php

declare(strict_types=1);

namespace Tests\Feature\Deploy;

use App\Console\Commands\DeployMigrate;
use App\Deploy\ContractMigrationOutsidePhase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DeployMigrateContractTest extends TestCase
{
    use RefreshDatabase;

    private const string TABLE = 'ft_contract_probe';

    private const string MIGRATION = '2099_02_01_000000_drop_legacy_from_contract_probe';

    /** @var list<string> */
    protected $connectionsToTransact = [];

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists(self::TABLE);
        Schema::create(self::TABLE, function ($table): void {
            $table->id();
            $table->string('legacy')->nullable();
            $table->string('current')->nullable();
        });

        $this->directory = storage_path('framework/testing/contract-'.Str::random(8));
        File::ensureDirectoryExists($this->directory.'/contract');
        $this->app->make('migrator')->path($this->directory);
        $this->releases(['2.0.0', '2.0.1', '2.0.2', '2.0.3']);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLE);
        DB::table('migrations')->where('migration', 'like', '2099_%')->delete();
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_plain_migrate_does_not_pick_up_the_contract_folder(): void
    {
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]");

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $this->assertLegacyColumnKept();
    }

    public function test_migrate_with_the_contract_path_is_stopped_by_the_gate(): void
    {
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]");

        $this->expectException(ContractMigrationOutsidePhase::class);

        try {
            Artisan::call('migrate', ['--force' => true, '--realpath' => true, '--path' => $this->directory.'/contract']);
        } finally {
            $this->assertLegacyColumnKept();
        }
    }

    public function test_a_marked_migration_outside_the_contract_folder_is_stopped_by_the_gate(): void
    {
        File::put("{$this->directory}/".self::MIGRATION.'.php', $this->contractSource("#[UnusedSince('2.0.1')]"));

        $this->expectException(ContractMigrationOutsidePhase::class);

        try {
            Artisan::call('migrate', ['--force' => true]);
        } finally {
            $this->assertLegacyColumnKept();
        }
    }

    public function test_the_expand_phase_ignores_pending_contract_migrations(): void
    {
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]");

        $this->artisan('ft:migrate')->assertSuccessful();

        $this->assertLegacyColumnKept();
    }

    public function test_a_due_contract_migration_runs_and_reports_the_rollback_floor(): void
    {
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]");

        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->expectsOutputToContain('due: 1')
            ->expectsOutputToContain('rollback floor: 2.0.2')
            ->assertSuccessful();

        $this->assertFalse(Schema::hasColumn(self::TABLE, 'legacy'));
        $this->assertTrue(DB::table('migrations')->where('migration', self::MIGRATION)->exists());
    }

    public function test_the_installed_version_is_added_to_the_release_list(): void
    {
        $this->releases(['2.0.0', '2.0.1', '2.0.2']);
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]");

        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->expectsOutputToContain('due: 1')
            ->assertSuccessful();

        $this->assertFalse(Schema::hasColumn(self::TABLE, 'legacy'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function deferredContracts(): iterable
    {
        yield 'one release after UnusedSince' => ['2.0.2', '2.0.2', '2.0.1', 'at least 2 are required'];
        yield 'UnusedSince is the installed release' => ['2.0.3', '2.0.3', '2.0.2', 'at least 2 are required'];
        yield 'UnusedSince is not a release' => ['2.0.3', '2.0.2', '2.0.1-rc.1', 'not a release in the release manifest'];
        yield 'the rollback target still uses it' => ['2.0.3', '2.0.1', '2.0.1', 'is not a release after UnusedSince'];
        yield 'the rollback target is older' => ['2.0.3', '2.0.0', '2.0.1', 'is not a release after UnusedSince'];
    }

    #[DataProvider('deferredContracts')]
    public function test_a_contract_migration_that_is_not_due_is_deferred(string $installed, string $rollbackTarget, string $unusedSince, string $reason): void
    {
        $this->addContract(self::MIGRATION, "#[UnusedSince('{$unusedSince}')]");

        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => $installed, '--rollback-target' => $rollbackTarget])
            ->expectsOutputToContain($reason)
            ->expectsOutputToContain('due: 0')
            ->assertSuccessful();

        $this->assertLegacyColumnKept();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidMarkings(): iterable
    {
        yield 'no marking' => [''];
        yield 'not a version' => ["#[UnusedSince('soon')]"];
        yield 'no argument' => ['#[UnusedSince]'];
    }

    #[DataProvider('invalidMarkings')]
    public function test_a_contract_migration_without_a_valid_marking_is_refused(string $marking): void
    {
        $this->addContract('2099_02_01_000001_marked', "#[UnusedSince('2.0.1')]", 'current');
        $this->addContract(self::MIGRATION, $marking);

        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->expectsOutputToContain('Contract phase refused')
            ->expectsOutputToContain(self::MIGRATION)
            ->assertExitCode(DeployMigrate::REFUSED);

        $this->assertLegacyColumnKept();
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'current'));
    }

    public function test_an_unanalysable_contract_migration_is_refused(): void
    {
        File::put("{$this->directory}/contract/".self::MIGRATION.'.php', "<?php\n\nclass NamedContractMigrationForTest {}\n");

        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->assertExitCode(DeployMigrate::REFUSED);
    }

    public function test_the_check_option_runs_nothing(): void
    {
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]");

        $this->artisan('ft:migrate', ['--contract' => true, '--check' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->expectsOutputToContain('due: 1')
            ->assertSuccessful();

        $this->assertLegacyColumnKept();
    }

    public function test_the_contract_phase_is_refused_while_expand_migrations_are_pending(): void
    {
        File::put("{$this->directory}/2099_02_01_000002_expand.php", "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\n\nreturn new class extends Migration\n{\n    public function up(): void {}\n};\n");
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]");

        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->expectsOutputToContain('the expand migrations must run first')
            ->assertExitCode(DeployMigrate::REFUSED);

        $this->assertLegacyColumnKept();
    }

    public function test_the_release_policy_needs_both_versions(): void
    {
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]");

        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => '2.0.3'])->assertExitCode(2);
        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => '2.0.1-rc.1', '--rollback-target' => '2.0.0'])
            ->expectsOutputToContain('not in the release manifest')
            ->assertExitCode(2);

        $this->assertLegacyColumnKept();
    }

    public function test_without_the_release_policy_every_marked_migration_runs_outside_production(): void
    {
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.3')]");

        $this->artisan('ft:migrate', ['--contract' => true, '--all' => true])->assertSuccessful();

        $this->assertFalse(Schema::hasColumn(self::TABLE, 'legacy'));
    }

    public function test_without_the_release_policy_is_refused_in_production(): void
    {
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]");
        $this->app['env'] = 'production';

        try {
            $this->artisan('ft:migrate', ['--contract' => true, '--all' => true])->assertExitCode(2);
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertLegacyColumnKept();
    }

    public function test_a_failing_contract_migration_reports_the_failure_and_keeps_it_pending(): void
    {
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]", 'missing_column');

        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->expectsOutputToContain('Contract migration failed')
            ->assertExitCode(1);

        $this->assertFalse(DB::table('migrations')->where('migration', self::MIGRATION)->exists());
    }

    public function test_the_rollback_floor_covers_every_applied_contract_migration(): void
    {
        $this->addContract('2099_02_01_000001_first', "#[UnusedSince('2.0.0')]", 'current');
        $this->addContract(self::MIGRATION, "#[UnusedSince('2.0.1')]");

        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->expectsOutputToContain('due: 2')
            ->expectsOutputToContain('rollback floor: 2.0.2')
            ->assertSuccessful();

        $this->artisan('ft:migrate', ['--contract' => true, '--installed' => '2.0.3', '--rollback-target' => '2.0.2'])
            ->expectsOutputToContain('due: 0')
            ->expectsOutputToContain('rollback floor: 2.0.2')
            ->assertSuccessful();
    }

    private function assertLegacyColumnKept(): void
    {
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'legacy'));
        $this->assertFalse(DB::table('migrations')->where('migration', self::MIGRATION)->exists());
    }

    /**
     * @param  list<string>  $releases
     */
    private function releases(array $releases): void
    {
        $path = "{$this->directory}/release-manifest.json";
        File::put($path, (string) json_encode(['releases' => $releases]));
        config(['deploy.release_manifest' => $path]);
    }

    private function addContract(string $name, string $marking, string $column = 'legacy'): void
    {
        File::put("{$this->directory}/contract/{$name}.php", $this->contractSource($marking, $column));
    }

    private function contractSource(string $marking, string $column = 'legacy'): string
    {
        $table = self::TABLE;

        return <<<PHP
            <?php

            use App\\Database\\UnusedSince;
            use Illuminate\\Database\\Migrations\\Migration;
            use Illuminate\\Support\\Facades\\Schema;

            return new {$marking} class extends Migration
            {
                public function up(): void
                {
                    Schema::table('{$table}', fn (\$table) => \$table->dropColumn('{$column}'));
                }
            };
            PHP;
    }
}

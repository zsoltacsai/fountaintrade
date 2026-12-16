<?php

declare(strict_types=1);

namespace Tests\Feature\Deploy;

use App\Console\Commands\DeployMigrate;
use App\Deploy\DestructiveMigrationGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DeployMigrateExpandTest extends TestCase
{
    use RefreshDatabase;

    private const string ADDITIVE = <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Support\Facades\DB;

        return new class extends Migration
        {
            public function up(): void
            {
                DB::table('cache')->insert(['key' => 'expand-only-test', 'value' => 'migrated', 'expiration' => 4102444800]);
            }
        };
        PHP;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = storage_path('framework/testing/migrations-'.Str::random(8));
        File::ensureDirectoryExists($this->directory);
        $this->app->make('migrator')->path($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_expand_only_migrations_are_run(): void
    {
        $this->addMigration('2099_01_01_000000_additive_change', self::ADDITIVE);

        $this->artisan('ft:migrate')->assertSuccessful();

        $this->assertSame('migrated', DB::table('cache')->where('key', 'expand-only-test')->value('value'));
        $this->assertTrue(DB::table('migrations')->where('migration', '2099_01_01_000000_additive_change')->exists());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function destructiveSchemaChanges(): iterable
    {
        yield 'drop column' => ["Schema::table('users', fn (\$table) => \$table->dropColumn('name'));"];
        yield 'rename column' => ["Schema::table('users', fn (\$table) => \$table->renameColumn('name', 'full_name'));"];
        yield 'drop table' => ["Schema::dropIfExists('password_reset_tokens');"];
        yield 'rename table' => ["Schema::rename('sessions', 'user_sessions');"];
        yield 'raw drop' => ["DB::statement('ALTER TABLE users DROP COLUMN name');"];
        yield 'truncate' => ["DB::table('cache')->truncate();"];
    }

    #[DataProvider('destructiveSchemaChanges')]
    public function test_destructive_migrations_are_refused_and_nothing_is_migrated(string $change): void
    {
        $this->addMigration('2099_01_01_000000_additive_change', self::ADDITIVE);
        $this->addMigration('2099_01_01_000001_destructive_change', $this->migration($change));

        $this->artisan('ft:migrate')
            ->expectsOutputToContain('Destructive migration refused')
            ->expectsOutputToContain('2099_01_01_000001_destructive_change')
            ->assertExitCode(DeployMigrate::REFUSED);

        $this->assertFalse(DB::table('cache')->where('key', 'expand-only-test')->exists());
        $this->assertFalse(DB::table('migrations')->where('migration', 'like', '2099_%')->exists());
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('users', 'name'));
    }

    public function test_adding_columns_and_dropping_an_index_is_allowed(): void
    {
        $this->addMigration('2099_01_01_000002_expand', $this->migration(
            "Schema::table('users', function (\$table) { \$table->string('nickname')->nullable(); }); Schema::table('sessions', fn (\$table) => \$table->dropIndex('sessions_last_activity_index'));",
        ));

        $this->artisan('ft:migrate --check')
            ->expectsOutputToContain('expand-only')
            ->assertSuccessful();

        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('users', 'nickname'));
    }

    public function test_a_column_of_a_table_created_in_the_same_pending_batch_may_be_relaxed(): void
    {
        $this->addMigration('2099_01_01_000004_create_guard_probe', $this->migration(
            "Schema::create('guard_probe', function (\$table) { \$table->id(); \$table->integer('amount'); });",
        ));
        $this->addMigration('2099_01_01_000005_relax_guard_probe', $this->migration(
            "Schema::table('guard_probe', fn (\$table) => \$table->integer('amount')->nullable()->change());",
        ));

        try {
            $this->artisan('ft:migrate')->assertSuccessful();

            $column = collect(DB::getSchemaBuilder()->getColumns('guard_probe'))->firstWhere('name', 'amount');
            $this->assertTrue($column['nullable']);
        } finally {
            DB::getSchemaBuilder()->dropIfExists('guard_probe');
            DB::table('migrations')->where('migration', 'like', '2099_%')->delete();
        }
    }

    public function test_altering_a_table_before_the_migration_that_creates_it_is_refused(): void
    {
        $this->addMigration('2099_01_01_000006_relax_late_probe', $this->migration(
            "Schema::table('guard_late_probe', fn (\$table) => \$table->integer('amount')->nullable()->change());",
        ));
        $this->addMigration('2099_01_01_000007_create_late_probe', $this->migration(
            "Schema::create('guard_late_probe', function (\$table) { \$table->id(); \$table->integer('amount'); });",
        ));

        $this->artisan('ft:migrate --check')
            ->expectsOutputToContain('2099_01_01_000006_relax_late_probe')
            ->assertExitCode(DeployMigrate::REFUSED);
    }

    public function test_a_table_created_in_the_batch_does_not_exempt_other_tables(): void
    {
        $this->addMigration('2099_01_01_000008_create_other_probe', $this->migration(
            "Schema::create('guard_other_probe', function (\$table) { \$table->id(); });",
        ));
        $this->addMigration('2099_01_01_000009_shrink_users_name', $this->migration(
            "Schema::table('users', fn (\$table) => \$table->string('name', 100)->change());",
        ));

        $this->artisan('ft:migrate --check')
            ->expectsOutputToContain('2099_01_01_000009_shrink_users_name')
            ->assertExitCode(DeployMigrate::REFUSED);
    }

    public function test_a_migration_that_cannot_be_analysed_is_refused(): void
    {
        $this->addMigration('2099_01_01_000003_named_class', "<?php\n\nclass NamedClassMigrationForGuardTest {}\n");

        $this->artisan('ft:migrate --check')->assertExitCode(DeployMigrate::REFUSED);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function statements(): iterable
    {
        yield 'create table' => ['create table `notes` (`id` bigint unsigned not null auto_increment primary key)', false];
        yield 'add column' => ['alter table `users` add `nickname` varchar(255) null', false];
        yield 'add index' => ['alter table `users` add index `users_nickname_index`(`nickname`)', false];
        yield 'drop index' => ['alter table `users` drop index `users_nickname_index`', false];
        yield 'drop foreign key' => ['alter table `orders` drop foreign key `orders_user_id_foreign`', true];
        yield 'drop primary key' => ['alter table `orders` drop primary key', true];
        yield 'drop constraint' => ['alter table `orders` drop constraint `orders_total_check`', true];
        yield 'drop check' => ['alter table `orders` drop check `orders_total_check`', true];
        yield 'modify column' => ['alter table `users` modify `name` varchar(100) not null', true];
        yield 'insert mentioning drop' => ["insert into `notes` (`body`) values ('drop table users')", false];
        yield 'drop column' => ['alter table `users` drop `name`', true];
        yield 'drop column keyword' => ['ALTER TABLE users DROP COLUMN name', true];
        yield 'drop table' => ['drop table if exists `users`', true];
        yield 'rename table' => ['rename table `users` to `people`', true];
        yield 'alter rename' => ['alter table `users` rename to `people`', true];
        yield 'rename column' => ['alter table `users` rename column `name` to `full_name`', true];
        yield 'change column' => ['alter table `users` change `name` `full_name` varchar(255) not null', true];
        yield 'truncate' => ['truncate table `cache`', true];
    }

    #[DataProvider('statements')]
    public function test_statements_are_classified(string $statement, bool $destructive): void
    {
        $this->assertSame($destructive, DestructiveMigrationGuard::isDestructive($statement));
    }

    private function migration(string $change): string
    {
        return "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        {$change}\n    }\n};\n";
    }

    private function addMigration(string $name, string $source): void
    {
        File::put("{$this->directory}/{$name}.php", $source);
    }
}

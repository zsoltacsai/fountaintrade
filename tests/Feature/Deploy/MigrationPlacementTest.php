<?php

declare(strict_types=1);

namespace Tests\Feature\Deploy;

use App\Deploy\ContractMigrations;
use App\Deploy\ContractMigrationShape;
use App\Deploy\DestructiveMigrationGuard;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MigrationPlacementTest extends TestCase
{
    /**
     * @return list<string>
     */
    public static function migrationDirectories(): array
    {
        $root = dirname(__DIR__, 3);

        return [$root.'/database/migrations', ...(glob($root.'/modules/*/database/migrations', GLOB_ONLYDIR) ?: [])];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function expandMigrations(): iterable
    {
        foreach (self::migrationDirectories() as $directory) {
            foreach (glob($directory.'/*_*.php') ?: [] as $path) {
                yield basename($path) => [$path];
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function contractMigrations(): iterable
    {
        foreach (self::migrationDirectories() as $directory) {
            foreach (glob($directory.'/'.ContractMigrations::DIRECTORY.'/*_*.php') ?: [] as $path) {
                yield basename($path) => [$path];
            }
        }
    }

    public function test_the_application_and_every_module_are_scanned(): void
    {
        $this->assertNotEmpty(iterator_to_array(self::expandMigrations()));
        $this->assertContains(dirname(__DIR__, 3).'/database/migrations', self::migrationDirectories());
    }

    #[DataProvider('expandMigrations')]
    public function test_an_expand_migration_has_no_destructive_statement(string $path): void
    {
        $guard = $this->app->make(DestructiveMigrationGuard::class);

        $this->assertSame([], $guard->destructiveStatements($guard->analyse($path)), 'Destructive statements belong to a marked migration in the contract folder.');
    }

    #[DataProvider('expandMigrations')]
    public function test_an_expand_migration_is_not_marked_as_contract(string $path): void
    {
        $migration = (new Filesystem)->getRequire($path);

        $this->assertIsObject($migration);
        $this->assertFalse(ContractMigrations::isContract($migration), 'A migration marked with #[UnusedSince] belongs to the contract folder.');
    }

    public function test_every_contract_migration_is_marked_with_unused_since(): void
    {
        $contracts = $this->app->make(ContractMigrations::class);
        $guard = $this->app->make(DestructiveMigrationGuard::class);
        $unmarked = [];

        foreach (self::contractMigrations() as $name => [$path]) {
            $statements = $guard->analyse($path);

            if (in_array(DestructiveMigrationGuard::UNANALYSABLE, $statements, true) || $contracts->marking($path) === null || ContractMigrationShape::problem($statements) !== null) {
                $unmarked[] = $name;
            }
        }

        $this->assertSame([], $unmarked, 'A contract migration needs #[UnusedSince("X.Y.Z")], must be an anonymous Migration class and must remove exactly one element idempotently.');
    }
}

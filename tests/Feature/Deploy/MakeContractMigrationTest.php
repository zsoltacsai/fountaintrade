<?php

declare(strict_types=1);

namespace Tests\Feature\Deploy;

use App\Deploy\ContractMigrations;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class MakeContractMigrationTest extends TestCase
{
    /** @var list<string> */
    private array $created = [];

    private bool $removeContractDirectory = false;

    protected function tearDown(): void
    {
        foreach ($this->created as $path) {
            File::delete($path);
        }

        $contractDirectory = base_path('modules/Core/database/migrations/contract');

        if ($this->removeContractDirectory && File::isDirectory($contractDirectory) && File::files($contractDirectory) === []) {
            File::deleteDirectory($contractDirectory);
        }

        parent::tearDown();
    }

    public function test_it_creates_a_marked_contract_migration(): void
    {
        $before = File::glob(database_path('migrations/contract/*.php'));

        $this->artisan('ft:make:contract-migration', ['name' => 'drop_title_from_items', '--unused-since' => '2.3.0', '--table' => 'items', '--column' => 'title'])
            ->expectsOutputToContain('Contract migration')
            ->assertSuccessful();

        $this->created = array_values(array_diff(File::glob(database_path('migrations/contract/*.php')), $before));

        $this->assertCount(1, $this->created);
        $this->assertMatchesRegularExpression('/\d{4}_\d{2}_\d{2}_\d{6}_drop_title_from_items\.php$/', $this->created[0]);
        $this->assertSame('2.3.0', $this->app->make(ContractMigrations::class)->marking($this->created[0])?->value);
        $this->assertStringContainsString("dropColumn('title')", File::get($this->created[0]));
        $this->assertStringContainsString("OnlineSchema::table('items'", File::get($this->created[0]));
    }

    public function test_it_creates_the_migration_in_the_module_contract_folder(): void
    {
        $directory = base_path('modules/Core/database/migrations/contract');
        $this->removeContractDirectory = ! File::isDirectory($directory);
        $before = File::glob($directory.'/*.php');

        $this->artisan('ft:make:contract-migration', ['name' => 'drop_legacy', '--unused-since' => '2.0.1', '--table' => 'core_things', '--module' => 'Core'])
            ->assertSuccessful();

        $this->created = array_values(array_diff(File::glob($directory.'/*.php'), $before));

        $this->assertCount(1, $this->created);
        $this->assertMatchesRegularExpression('/\d{4}_\d{2}_\d{2}_\d{6}_drop_legacy\.php$/', $this->created[0]);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->artisan('ft:make:contract-migration', ['name' => 'drop_x', '--unused-since' => 'next', '--table' => 'items'])->assertExitCode(2);
        $this->artisan('ft:make:contract-migration', ['name' => 'drop_x', '--unused-since' => '2.0.0', '--table' => 'items; drop'])->assertExitCode(2);
        $this->artisan('ft:make:contract-migration', ['name' => 'drop_x', '--unused-since' => '2.0.0', '--table' => 'items', '--module' => '../x'])->assertExitCode(2);
        $this->artisan('ft:make:contract-migration', ['name' => 'drop_x', '--unused-since' => '2.0.0', '--table' => 'items', '--module' => 'Missing'])->assertExitCode(2);

        $this->assertSame([], File::glob(database_path('migrations/contract/*_drop_x.php')));
    }
}

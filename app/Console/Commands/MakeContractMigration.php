<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Deploy\ContractMigrations;
use App\Deploy\SemanticVersion;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

final class MakeContractMigration extends Command
{
    protected $signature = 'ft:make:contract-migration
        {name : The migration name, e.g. drop_title_from_catalog_products}
        {--unused-since= : The first release that no longer reads the element (X.Y.Z)}
        {--table= : The table to change}
        {--column=old_column : The column to drop}
        {--module= : The module folder under modules/ (default: database/migrations)}';

    protected $description = 'Create a contract (destructive) migration in the contract folder with its #[UnusedSince] marking';

    public function handle(Filesystem $files): int
    {
        $name = Str::snake((string) $this->argument('name'));
        $unusedSince = (string) $this->option('unused-since');
        $table = (string) $this->option('table');
        $column = (string) $this->option('column');
        $module = (string) $this->option('module');

        if (! SemanticVersion::isValid($unusedSince)) {
            $this->components->error('--unused-since must be a semantic version (X.Y.Z): the first release that no longer reads the element.');

            return self::INVALID;
        }

        if (array_filter([$name, $table, $column], static fn (string $identifier): bool => preg_match('/^[a-z][a-z0-9_]*$/', $identifier) !== 1) !== []) {
            $this->components->error('The name, --table and --column must be snake_case identifiers.');

            return self::INVALID;
        }

        if ($module !== '' && preg_match('/^[A-Z][A-Za-z0-9]*$/', $module) !== 1) {
            $this->components->error('--module must be a module folder name, e.g. Catalog.');

            return self::INVALID;
        }

        $directory = $module === ''
            ? database_path('migrations/'.ContractMigrations::DIRECTORY)
            : base_path("modules/{$module}/database/migrations/".ContractMigrations::DIRECTORY);

        if ($module !== '' && ! $files->isDirectory(base_path("modules/{$module}"))) {
            $this->components->error("The module {$module} does not exist.");

            return self::INVALID;
        }

        $files->ensureDirectoryExists($directory);
        $path = $directory.'/'.date('Y_m_d_His').'_'.$name.'.php';

        $files->put($path, str_replace(
            ['{{ unusedSince }}', '{{ table }}', '{{ column }}'],
            [$unusedSince, $table, $column],
            $files->get(__DIR__.'/stubs/contract-migration.stub'),
        ));

        $this->components->info(sprintf('Contract migration [%s] created.', str_replace(base_path().DIRECTORY_SEPARATOR, '', $path)));

        return self::SUCCESS;
    }
}

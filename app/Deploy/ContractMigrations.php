<?php

declare(strict_types=1);

namespace App\Deploy;

use App\Database\UnusedSince;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use ReflectionObject;
use Throwable;

final readonly class ContractMigrations
{
    public const string DIRECTORY = 'contract';

    public function __construct(
        private Migrator $migrator,
        private Filesystem $files,
    ) {}

    public static function isContractPath(string $path): bool
    {
        return str_contains(str_replace('\\', '/', $path), '/migrations/'.self::DIRECTORY.'/');
    }

    public static function isContract(object $migration): bool
    {
        $reflection = new ReflectionObject($migration);
        $file = $reflection->getFileName();

        return $reflection->getAttributes(UnusedSince::class) !== []
            || ($file !== false && self::isContractPath($file));
    }

    /**
     * @return list<string>
     */
    public function directories(): array
    {
        $directories = [];

        foreach ([database_path('migrations'), ...$this->migrator->paths()] as $path) {
            $directory = rtrim($path, '/\\').DIRECTORY_SEPARATOR.self::DIRECTORY;

            if (is_dir($directory)) {
                $directories[realpath($directory) ?: $directory] = true;
            }
        }

        return array_keys($directories);
    }

    /**
     * @return array<string, string>
     */
    public function files(): array
    {
        /** @var array<string, string> $files */
        $files = $this->migrator->getMigrationFiles($this->directories());

        return $files;
    }

    /**
     * @return array<string, string>
     */
    public function pending(): array
    {
        $ran = $this->ran();

        return array_filter($this->files(), static fn (string $name): bool => ! in_array($name, $ran, true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @return array<string, string>
     */
    public function applied(): array
    {
        $ran = $this->ran();

        return array_filter($this->files(), static fn (string $name): bool => in_array($name, $ran, true), ARRAY_FILTER_USE_KEY);
    }

    public function marking(string $path): ?SemanticVersion
    {
        try {
            $migration = $this->files->getRequire($path);
        } catch (Throwable) {
            return null;
        }

        if (! $migration instanceof Migration) {
            return null;
        }

        $attributes = (new ReflectionObject($migration))->getAttributes(UnusedSince::class);

        if (count($attributes) !== 1) {
            return null;
        }

        try {
            $version = $attributes[0]->newInstance()->version;
        } catch (Throwable) {
            return null;
        }

        return SemanticVersion::isValid($version) ? SemanticVersion::parse($version) : null;
    }

    /**
     * @return list<string>
     */
    private function ran(): array
    {
        if (! $this->migrator->repositoryExists()) {
            return [];
        }

        /** @var list<string> $ran */
        $ran = $this->migrator->getRepository()->getRan();

        return $ran;
    }
}

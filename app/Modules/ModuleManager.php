<?php

declare(strict_types=1);

namespace App\Modules;

use Composer\Semver\Semver;
use Illuminate\Support\ServiceProvider;
use OutOfBoundsException;
use UnexpectedValueException;

final class ModuleManager
{
    /** @var array<string, ModuleManifest>|null */
    private ?array $modules = null;

    public function __construct(private readonly string $path) {}

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return array<string, ModuleManifest>
     */
    public function all(): array
    {
        return $this->modules ??= $this->discover();
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->all());
    }

    public function get(string $name): ModuleManifest
    {
        return $this->all()[$name] ?? throw new OutOfBoundsException(sprintf('Module [%s] is not installed.', $name));
    }

    /**
     * @return list<string>
     */
    public function hiddenFeatures(): array
    {
        $hidden = [];

        foreach ($this->all() as $module) {
            foreach ($module->features as $feature) {
                if ($feature->hidden) {
                    $hidden[] = $feature->name;
                }
            }
        }

        return $hidden;
    }

    /**
     * @return list<class-string<ServiceProvider>>
     */
    public function providers(): array
    {
        $providers = [];

        foreach ($this->all() as $module) {
            array_push($providers, ...$module->providers);
        }

        return $providers;
    }

    /**
     * @return array<string, ModuleManifest>
     */
    private function discover(): array
    {
        if (! is_dir($this->path)) {
            return [];
        }

        $directories = glob($this->path.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [];
        sort($directories);

        $modules = [];

        foreach ($directories as $directory) {
            $file = $directory.DIRECTORY_SEPARATOR.'module.json';

            if (! is_file($file)) {
                throw InvalidModuleManifest::at($file, 'every module directory must contain a module.json');
            }

            $module = ModuleManifest::fromFile($file);

            if (isset($modules[$module->name])) {
                throw InvalidModuleManifest::at($file, sprintf('module name [%s] is already used by [%s]', $module->name, $modules[$module->name]->path));
            }

            $modules[$module->name] = $module;
        }

        $this->assertRequirements($modules);

        return $this->sortByDependencies($modules);
    }

    /**
     * @param  array<string, ModuleManifest>  $modules
     */
    private function assertRequirements(array $modules): void
    {
        foreach ($modules as $module) {
            foreach ($module->requires as $dependency => $constraint) {
                $source = $module->path.DIRECTORY_SEPARATOR.'module.json';

                if (! isset($modules[$dependency])) {
                    throw InvalidModuleManifest::at($source, sprintf('required module [%s] is not installed', $dependency));
                }

                try {
                    $satisfied = Semver::satisfies($modules[$dependency]->version, $constraint);
                } catch (UnexpectedValueException) {
                    throw InvalidModuleManifest::at($source, sprintf('"requires.%s" has an invalid constraint [%s]', $dependency, $constraint));
                }

                if (! $satisfied) {
                    throw InvalidModuleManifest::at($source, sprintf(
                        'requires [%s %s] but version %s is installed',
                        $dependency,
                        $constraint,
                        $modules[$dependency]->version,
                    ));
                }
            }
        }
    }

    /**
     * @param  array<string, ModuleManifest>  $modules
     * @return array<string, ModuleManifest>
     */
    private function sortByDependencies(array $modules): array
    {
        $sorted = [];
        $visiting = [];

        $visit = function (string $name, array $trail) use (&$visit, &$sorted, &$visiting, $modules): void {
            if (isset($sorted[$name])) {
                return;
            }

            if (isset($visiting[$name])) {
                throw InvalidModuleManifest::at(
                    $modules[$name]->path.DIRECTORY_SEPARATOR.'module.json',
                    'circular dependency: '.implode(' -> ', [...$trail, $name]),
                );
            }

            $visiting[$name] = true;

            foreach (array_keys($modules[$name]->requires) as $dependency) {
                $visit($dependency, [...$trail, $name]);
            }

            unset($visiting[$name]);
            $sorted[$name] = $modules[$name];
        };

        foreach (array_keys($modules) as $name) {
            $visit($name, []);
        }

        return $sorted;
    }
}

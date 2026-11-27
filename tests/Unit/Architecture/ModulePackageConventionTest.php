<?php

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Architecture\ModuleBoundaries;

final class ModulePackageConventionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function modules(): iterable
    {
        foreach (ModuleBoundaries::moduleNamespaces() as $module => $namespace) {
            yield $module => [$module, $namespace];
        }
    }

    public function test_at_least_one_module_is_checked(): void
    {
        $this->assertNotEmpty(ModuleBoundaries::moduleNamespaces());
    }

    #[DataProvider('modules')]
    public function test_module_package_autoloads_only_its_conventional_namespace(string $module, string $namespace): void
    {
        $composer = $this->readJson(dirname(__DIR__, 3).'/modules/'.$module.'/composer.json');

        $this->assertSame([$namespace.'\\' => 'src/'], $composer['autoload']['psr-4'] ?? null);
        $this->assertArrayNotHasKey('autoload-dev', $composer);
        $this->assertArrayNotHasKey('laravel', $composer['extra'] ?? []);
    }

    #[DataProvider('modules')]
    public function test_module_tests_are_autoloaded_from_the_root_package(string $module, string $namespace): void
    {
        $root = $this->readJson(dirname(__DIR__, 3).'/composer.json');

        $this->assertSame('modules/'.$module.'/tests/', $root['autoload-dev']['psr-4'][$namespace.'\\Tests\\'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $file): array
    {
        $decoded = json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($decoded);

        return $decoded;
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Reports\Providers\ReportsServiceProvider;
use Tests\TestCase;

final class ReportsModuleTest extends TestCase
{
    public function test_reports_module_is_discovered_from_its_manifest(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('reports'));

        $reports = $modules->get('reports');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $reports->version);
        $this->assertSame(['core', 'catalog', 'inventory', 'pos', 'purchasing', 'invoicing'], array_keys($reports->requires));
        $this->assertSame([ReportsServiceProvider::class], $reports->providers);
        $this->assertArrayHasKey('reports.view', $reports->permissions);
        $this->assertArrayHasKey('reports.export', $reports->permissions);
    }

    public function test_reports_service_provider_is_registered(): void
    {
        $this->assertInstanceOf(ReportsServiceProvider::class, $this->app->getProvider(ReportsServiceProvider::class));
    }

    public function test_manifest_version_matches_the_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-reports', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }

    public function test_the_module_has_no_migrations(): void
    {
        $this->assertDirectoryDoesNotExist(dirname(__DIR__).'/database/migrations');
    }
}

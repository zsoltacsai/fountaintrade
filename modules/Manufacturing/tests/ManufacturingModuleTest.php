<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Manufacturing\Providers\ManufacturingServiceProvider;
use Tests\TestCase;

final class ManufacturingModuleTest extends TestCase
{
    public function test_the_module_is_discovered_from_its_manifest(): void
    {
        $module = $this->app->make(ModuleManager::class)->get('manufacturing');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $module->version);
        $this->assertSame([ManufacturingServiceProvider::class], $module->providers);
        $this->assertSame(['core', 'catalog', 'inventory', 'purchasing'], array_keys($module->requires));
        $this->assertSame(realpath(dirname(__DIR__)), realpath($module->path));
    }

    public function test_the_service_provider_is_registered(): void
    {
        $this->assertInstanceOf(ManufacturingServiceProvider::class, $this->app->getProvider(ManufacturingServiceProvider::class));
    }

    public function test_the_manifest_version_matches_the_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-manufacturing', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }

    public function test_the_feature_flags_are_the_planned_ones(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($manifest);
        $this->assertSame([
            'manufacturing.boms',
            'manufacturing.orders',
            'manufacturing.costing',
            'manufacturing.purchase-suggestions',
            'manufacturing.sale-consumption',
            'manufacturing.routing',
        ], array_keys($manifest['features']));
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Catalog\Providers\CatalogServiceProvider;
use Tests\TestCase;

final class CatalogModuleTest extends TestCase
{
    public function test_catalog_module_is_discovered_from_its_manifest(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('catalog'));

        $catalog = $modules->get('catalog');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $catalog->version);
        $this->assertSame(['core' => '^2.0'], $catalog->requires);
        $this->assertSame([CatalogServiceProvider::class], $catalog->providers);
        $this->assertArrayHasKey('catalog.products.view', $catalog->permissions);
        $this->assertArrayHasKey('catalog.products.manage', $catalog->permissions);
        $this->assertSame(realpath(dirname(__DIR__)), realpath($catalog->path));
    }

    public function test_catalog_service_provider_is_registered(): void
    {
        $this->assertInstanceOf(CatalogServiceProvider::class, $this->app->getProvider(CatalogServiceProvider::class));
    }

    public function test_manifest_version_matches_the_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-catalog', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }
}

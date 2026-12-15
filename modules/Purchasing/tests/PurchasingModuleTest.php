<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Purchasing\Providers\PurchasingServiceProvider;
use Tests\TestCase;

final class PurchasingModuleTest extends TestCase
{
    public function test_purchasing_module_is_discovered_from_its_manifest(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('purchasing'));

        $purchasing = $modules->get('purchasing');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $purchasing->version);
        $this->assertSame(['core' => '^2.0', 'catalog' => '^2.0', 'inventory' => '^2.0'], $purchasing->requires);
        $this->assertSame([PurchasingServiceProvider::class], $purchasing->providers);
        $this->assertArrayHasKey('purchasing.view', $purchasing->permissions);
        $this->assertArrayHasKey('purchasing.manage', $purchasing->permissions);
    }

    public function test_purchasing_service_provider_is_registered(): void
    {
        $this->assertInstanceOf(PurchasingServiceProvider::class, $this->app->getProvider(PurchasingServiceProvider::class));
    }

    public function test_manifest_version_matches_the_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-purchasing', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }
}

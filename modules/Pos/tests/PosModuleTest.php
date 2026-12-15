<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Pos\Providers\PosServiceProvider;
use Tests\TestCase;

final class PosModuleTest extends TestCase
{
    public function test_pos_module_is_discovered_from_its_manifest(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('pos'));

        $pos = $modules->get('pos');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $pos->version);
        $this->assertSame(['core' => '^2.0', 'catalog' => '^2.0', 'customers' => '^2.0', 'inventory' => '^2.0'], $pos->requires);
        $this->assertSame([PosServiceProvider::class], $pos->providers);
        $this->assertArrayHasKey('pos.sales.view', $pos->permissions);
        $this->assertArrayHasKey('pos.sales.sell', $pos->permissions);
        $this->assertArrayHasKey('pos.returns.manage', $pos->permissions);
        $this->assertArrayHasKey('pos.closings.view', $pos->permissions);
        $this->assertArrayHasKey('pos.closings.manage', $pos->permissions);
        $this->assertArrayHasKey('pos.sales.manual-line', $pos->permissions);
        $this->assertArrayHasKey('pos.sales.approve-manual-line', $pos->permissions);
        $this->assertArrayHasKey('pos.settings.manage', $pos->permissions);
        $this->assertArrayHasKey('pos.devices.manage', $pos->permissions);
        $this->assertArrayHasKey('pos.sale-sound', $pos->features);
        $this->assertArrayHasKey('pos.offline', $pos->features);
    }

    public function test_pos_service_provider_is_registered(): void
    {
        $this->assertInstanceOf(PosServiceProvider::class, $this->app->getProvider(PosServiceProvider::class));
    }

    public function test_manifest_version_matches_the_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-pos', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }
}

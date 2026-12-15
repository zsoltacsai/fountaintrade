<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Core\Providers\CoreServiceProvider;
use Tests\TestCase;

final class CoreModuleTest extends TestCase
{
    public function test_core_module_is_discovered_from_its_manifest(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('core'));

        $core = $modules->get('core');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $core->version);
        $this->assertSame([], $core->requires);
        $this->assertSame([CoreServiceProvider::class], $core->providers);
        $this->assertSame(realpath(dirname(__DIR__)), realpath($core->path));
    }

    public function test_core_service_provider_is_registered(): void
    {
        $this->assertInstanceOf(CoreServiceProvider::class, $this->app->getProvider(CoreServiceProvider::class));
    }

    public function test_manifest_version_matches_the_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-core', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Cash\Providers\CashServiceProvider;
use Tests\TestCase;

final class CashModuleTest extends TestCase
{
    public function test_cash_module_is_discovered_from_its_manifest(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('cash-management'));

        $cash = $modules->get('cash-management');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $cash->version);
        $this->assertSame(['core' => '^2.0', 'inventory' => '^2.0', 'pos' => '^2.0'], $cash->requires);
        $this->assertSame([CashServiceProvider::class], $cash->providers);
        $this->assertArrayHasKey('cash-management.view', $cash->permissions);
        $this->assertArrayHasKey('cash-management.manage', $cash->permissions);
    }

    public function test_cash_service_provider_is_registered(): void
    {
        $this->assertInstanceOf(CashServiceProvider::class, $this->app->getProvider(CashServiceProvider::class));
    }

    public function test_manifest_version_matches_the_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-cash', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }
}

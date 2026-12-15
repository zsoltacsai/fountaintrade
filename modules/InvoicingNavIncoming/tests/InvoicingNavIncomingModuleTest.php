<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingNavIncoming\Tests;

use App\Modules\ModuleManager;
use FountainTrade\InvoicingNavIncoming\Providers\InvoicingNavIncomingServiceProvider;
use Tests\TestCase;

final class InvoicingNavIncomingModuleTest extends TestCase
{
    public function test_the_module_is_discovered_with_its_invoicing_dependency(): void
    {
        $module = $this->app->make(ModuleManager::class)->get('invoicing-nav-incoming');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $module->version);
        $this->assertSame(['core' => '^2.0', 'invoicing' => '^2.0'], $module->requires);
        $this->assertSame([InvoicingNavIncomingServiceProvider::class], $module->providers);
    }

    public function test_manifest_version_matches_its_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertSame('fountaintrade/module-invoicing-nav-incoming', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }
}

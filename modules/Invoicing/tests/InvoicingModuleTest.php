<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Invoicing\Providers\InvoicingServiceProvider;
use Tests\TestCase;

final class InvoicingModuleTest extends TestCase
{
    public function test_invoicing_module_is_discovered_from_its_manifest(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('invoicing'));

        $invoicing = $modules->get('invoicing');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $invoicing->version);
        $this->assertSame(['core' => '^2.0', 'customers' => '^2.0'], $invoicing->requires);
        $this->assertSame([InvoicingServiceProvider::class], $invoicing->providers);
        $this->assertArrayHasKey('invoicing.invoices.view', $invoicing->permissions);
        $this->assertArrayHasKey('invoicing.invoices.manage', $invoicing->permissions);
        foreach (['invoicing.invoices.issue', 'invoicing.invoices.send', 'invoicing.tax-reporting.view', 'invoicing.own.manage', 'invoicing.nav-credentials.manage', 'invoicing.incoming-invoices.view', 'invoicing.incoming-invoices.sync'] as $permission) {
            $this->assertArrayHasKey($permission, $invoicing->permissions);
        }
    }

    public function test_invoicing_service_provider_is_registered(): void
    {
        $this->assertInstanceOf(InvoicingServiceProvider::class, $this->app->getProvider(InvoicingServiceProvider::class));
    }

    public function test_manifest_version_matches_the_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-invoicing', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }
}

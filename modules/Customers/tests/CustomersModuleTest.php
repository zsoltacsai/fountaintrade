<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Customers\Providers\CustomersServiceProvider;
use Tests\TestCase;

final class CustomersModuleTest extends TestCase
{
    public function test_customers_module_is_discovered_from_its_manifest(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('customers'));

        $customers = $modules->get('customers');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $customers->version);
        $this->assertSame(['core' => '^2.0'], $customers->requires);
        $this->assertSame([CustomersServiceProvider::class], $customers->providers);
        $this->assertArrayHasKey('customers.view', $customers->permissions);
        $this->assertArrayHasKey('customers.manage', $customers->permissions);
        $this->assertSame(realpath(dirname(__DIR__)), realpath($customers->path));
    }

    public function test_customers_service_provider_is_registered(): void
    {
        $this->assertInstanceOf(CustomersServiceProvider::class, $this->app->getProvider(CustomersServiceProvider::class));
    }

    public function test_manifest_version_matches_the_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-customers', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }
}

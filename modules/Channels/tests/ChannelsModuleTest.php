<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Providers\ChannelsServiceProvider;
use FountainTrade\Channels\Services\InMemoryConnectorRegistry;
use Tests\TestCase;

final class ChannelsModuleTest extends TestCase
{
    public function test_the_module_is_discovered_from_its_manifest(): void
    {
        $module = $this->app->make(ModuleManager::class)->get('channels');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $module->version);
        $this->assertSame([ChannelsServiceProvider::class], $module->providers);
        $this->assertSame(['core', 'catalog', 'inventory', 'customers', 'invoicing'], array_keys($module->requires));
        $this->assertSame(realpath(dirname(__DIR__)), realpath($module->path));
    }

    public function test_the_manifest_version_matches_the_composer_package(): void
    {
        $composer = $this->manifestFile('composer.json');
        $manifest = $this->manifestFile('module.json');

        $this->assertSame('fountaintrade/module-channels', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }

    public function test_the_feature_flags_are_the_planned_ones(): void
    {
        $this->assertSame([
            'channels.connections',
            'channels.stock-sync',
            'channels.price-sync',
            'channels.orders',
            'channels.product-publish',
            'channels.order-documents',
            'channels.plugin-pairing',
            'channels.allegro',
            'channels.prestashop',
            'channels.shopify',
            'channels.feeds',
        ], array_keys($this->manifestFile('module.json')['features']));
    }

    public function test_the_application_binds_one_connector_registry(): void
    {
        $registry = $this->app->make(ConnectorRegistry::class);

        $this->assertInstanceOf(InMemoryConnectorRegistry::class, $registry);
        $this->assertSame($registry, $this->app->make(ConnectorRegistry::class));
        $this->assertSame(['allegro', 'prestashop', 'shopify', 'woocommerce'], $registry->keys());
    }

    /**
     * @return array<string, mixed>
     */
    private function manifestFile(string $file): array
    {
        $decoded = json_decode((string) file_get_contents(dirname(__DIR__).'/'.$file), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($decoded);

        return $decoded;
    }
}

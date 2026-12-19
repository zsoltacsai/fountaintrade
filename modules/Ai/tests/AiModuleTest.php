<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Ai\Providers\AiServiceProvider;
use FountainTrade\Ai\Tools\BuiltInTools;
use FountainTrade\Ai\Tools\ToolRegistry;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AiModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_module_is_discovered_from_its_manifest(): void
    {
        $module = $this->app->make(ModuleManager::class)->get('ai');

        $this->assertSame($this->manifestFile('module.json')['version'], $module->version);
        $this->assertSame([AiServiceProvider::class], $module->providers);
        $this->assertSame(['core', 'catalog', 'customers', 'inventory', 'pos'], array_keys($module->requires));
        $this->assertSame(realpath(dirname(__DIR__)), realpath($module->path));
    }

    public function test_the_manifest_version_matches_the_composer_package(): void
    {
        $composer = $this->manifestFile('composer.json');
        $manifest = $this->manifestFile('module.json');

        $this->assertSame('fountaintrade/module-ai', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }

    public function test_the_flags_are_the_tool_layer_the_proposals_and_the_live_model_and_all_are_off_by_default(): void
    {
        $this->assertSame(['ai.tools', 'ai.actions', 'ai.stock-advice', 'ai.live-model'], array_keys($this->manifestFile('module.json')['features']));
        $this->assertFalse($this->app->make(FeatureFlags::class)->active('ai.tools'));
        $this->assertFalse($this->app->make(FeatureFlags::class)->active('ai.actions'));
        $this->assertFalse($this->app->make(FeatureFlags::class)->active('ai.live-model'));
    }

    public function test_the_permissions_are_the_planned_ones(): void
    {
        $this->assertSame(
            ['ai.assistant.use', 'ai.tokens.manage', 'ai.actions.approve', 'ai.usage.view', 'ai.settings.manage'],
            array_keys($this->manifestFile('module.json')['permissions']),
        );
    }

    public function test_the_application_binds_one_registry_with_the_built_in_tools(): void
    {
        $registry = $this->app->make(ToolRegistry::class);

        $this->assertSame($registry, $this->app->make(ToolRegistry::class));
        $this->assertCount(count(BuiltInTools::all()), $registry->names());
        $this->assertSame(['get_product', 'get_stock_levels', 'list_low_stock', 'propose_stock_adjustment', 'sales_summary', 'search_customers', 'search_products', 'stock_findings'], $registry->names());
        $this->assertInstanceOf(ToolRunner::class, $this->app->make(ToolRunner::class));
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

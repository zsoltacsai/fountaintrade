<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests;

use App\Modules\ModuleManager;
use FountainTrade\Billing\Providers\BillingServiceProvider;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Tests\TestCase;

final class BillingModuleTest extends TestCase
{
    public function test_billing_module_is_discovered_from_its_manifest(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertTrue($modules->has('billing'));

        $billing = $modules->get('billing');

        $this->assertSame(json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR)['version'], $billing->version);
        $this->assertSame(['core' => '^2.0'], $billing->requires);
        $this->assertSame([BillingServiceProvider::class], $billing->providers);
        $this->assertSame([], $billing->plans);
        $this->assertArrayHasKey('billing.subscription.view', $billing->permissions);
        $this->assertSame(realpath(dirname(__DIR__)), realpath($billing->path));
    }

    public function test_the_subscription_flag_is_defined_and_off_by_default(): void
    {
        $modules = $this->app->make(ModuleManager::class);

        $this->assertArrayHasKey('billing.subscriptions', $modules->get('billing')->features);
        $this->assertFalse($this->app->make(FeatureFlags::class)->active('billing.subscriptions'));
    }

    public function test_billing_service_provider_is_registered(): void
    {
        $this->assertInstanceOf(BillingServiceProvider::class, $this->app->getProvider(BillingServiceProvider::class));
    }

    public function test_the_price_list_seed_is_a_deploy_expand_step(): void
    {
        $this->assertContains('ft:billing:prices:seed', (array) config('deploy.expand_commands'));
    }

    public function test_manifest_version_matches_the_composer_package(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertIsArray($composer);
        $this->assertIsArray($manifest);
        $this->assertSame('fountaintrade/module-billing', $composer['name']);
        $this->assertSame($manifest['version'], $composer['version']);
    }
}

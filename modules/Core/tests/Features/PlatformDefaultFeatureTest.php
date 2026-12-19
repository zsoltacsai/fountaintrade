<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Features;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PlatformDefaultFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defineFeature('core.alpha', 'Alpha feature');
        $this->defineFeature('core.beta', 'Beta feature');
        config(['features.platform_defaults' => ['core.alpha']]);
    }

    public function test_the_shipped_configuration_turns_cash_sessions_on_for_the_platform(): void
    {
        $shipped = require dirname(__DIR__, 2).'/config/features.php';

        $this->assertContains('cash-management.sessions', $shipped['platform_defaults']);
    }

    public function test_the_shipped_configuration_turns_the_pos_customer_search_on_for_the_platform(): void
    {
        $shipped = require dirname(__DIR__, 2).'/config/features.php';

        $this->assertContains('pos.customer-search', $shipped['platform_defaults']);
    }

    public function test_the_shipped_configuration_turns_the_setup_wizard_on_for_the_platform(): void
    {
        $shipped = require dirname(__DIR__, 2).'/config/features.php';

        $this->assertContains('core.onboarding', $shipped['platform_defaults']);
    }

    public function test_a_stored_off_value_turns_the_shipped_setup_wizard_default_off(): void
    {
        $shipped = require dirname(__DIR__, 2).'/config/features.php';
        config(['features.platform_defaults' => $shipped['platform_defaults']]);
        $this->defineFeature('core.onboarding', 'Setup wizard');
        $flags = $this->app->make(FeatureFlags::class);

        $this->assertTrue($flags->active('core.onboarding', FeatureContext::platform()));

        $this->disableFeature('core.onboarding', FeatureScope::tenant('7'));

        $this->assertTrue($flags->active('core.onboarding', new FeatureContext(tenantId: '8')));
        $this->assertFalse($flags->active('core.onboarding', new FeatureContext(tenantId: '7')));
    }

    public function test_a_default_flag_is_on_without_any_stored_value_and_others_stay_off(): void
    {
        $flags = $this->app->make(FeatureFlags::class);

        $this->assertTrue($flags->active('core.alpha', FeatureContext::platform()));
        $this->assertFalse($flags->active('core.beta', FeatureContext::platform()));
        $this->assertSame(0, DB::table('core_feature_flags')->count());
    }

    public function test_a_stored_platform_or_tenant_value_overrides_the_default(): void
    {
        $this->disableFeature('core.alpha', FeatureScope::tenant('7'));

        $flags = $this->app->make(FeatureFlags::class);

        $this->assertTrue($flags->active('core.alpha', FeatureContext::platform()));
        $this->assertFalse($flags->active('core.alpha', new FeatureContext(tenantId: '7')));

        $this->disableFeature('core.alpha');

        $this->assertFalse($flags->active('core.alpha', FeatureContext::platform()));
    }
}

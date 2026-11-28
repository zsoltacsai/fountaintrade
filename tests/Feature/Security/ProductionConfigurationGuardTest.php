<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Providers\AppServiceProvider;
use App\Security\InsecureConfiguration;
use App\Security\ProductionConfigurationGuard;
use Tests\TestCase;

final class ProductionConfigurationGuardTest extends TestCase
{
    public function test_debug_mode_prevents_booting_in_production(): void
    {
        $this->app->instance('env', 'production');
        config(['app.debug' => true, 'session.secure' => true]);

        $this->expectException(InsecureConfiguration::class);
        $this->expectExceptionMessage('APP_DEBUG must be false.');

        (new AppServiceProvider($this->app))->boot();
    }

    public function test_insecure_session_cookie_prevents_booting_in_production(): void
    {
        $this->app->instance('env', 'production');
        config(['app.debug' => false, 'session.secure' => null]);

        $this->expectException(InsecureConfiguration::class);
        $this->expectExceptionMessage('SESSION_SECURE_COOKIE must be true.');

        ProductionConfigurationGuard::check($this->app);
    }

    public function test_safe_production_configuration_boots(): void
    {
        $this->app->instance('env', 'production');
        config(['app.debug' => false, 'session.secure' => true]);

        ProductionConfigurationGuard::check($this->app);

        $this->addToAssertionCount(1);
    }

    public function test_other_environments_may_enable_debug_mode(): void
    {
        $this->app->instance('env', 'local');
        config(['app.debug' => true, 'session.secure' => null]);

        ProductionConfigurationGuard::check($this->app);

        $this->addToAssertionCount(1);
    }
}

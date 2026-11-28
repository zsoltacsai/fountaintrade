<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Providers\AppServiceProvider;
use App\Security\InsecureConfiguration;
use App\Security\ProductionConfigurationGuard;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function rejectedSameSiteValues(): iterable
    {
        yield 'none' => ['none'];
        yield 'None' => ['None'];
        yield 'unset' => [null];
    }

    #[DataProvider('rejectedSameSiteValues')]
    public function test_cross_site_session_cookie_prevents_booting_in_production(?string $sameSite): void
    {
        $this->app->instance('env', 'production');
        config(['app.debug' => false, 'session.secure' => true, 'session.same_site' => $sameSite]);

        $this->expectException(InsecureConfiguration::class);
        $this->expectExceptionMessage('SESSION_SAME_SITE must be lax or strict.');

        ProductionConfigurationGuard::check($this->app);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function allowedSameSiteValues(): iterable
    {
        yield 'lax' => ['lax'];
        yield 'strict' => ['strict'];
    }

    #[DataProvider('allowedSameSiteValues')]
    public function test_safe_production_configuration_boots(string $sameSite): void
    {
        $this->app->instance('env', 'production');
        config(['app.debug' => false, 'session.secure' => true, 'session.same_site' => $sameSite]);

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

<?php

declare(strict_types=1);

namespace Tests\Feature\FeatureFlags;

use App\Models\User;
use App\Modules\ModuleManifest;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Features\FeatureCatalog;
use FountainTrade\Core\Tests\Features\FakeTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class FeatureGatedRoutesTest extends TestCase
{
    use RefreshDatabase;

    private const string SAMPLE_MODULE = __DIR__.'/../../Fixtures/Modules/Pos';

    protected function setUp(): void
    {
        parent::setUp();

        $sample = ModuleManifest::fromFile(self::SAMPLE_MODULE.'/module.json');

        foreach ($sample->features as $feature) {
            $this->app->make(FeatureCatalog::class)->define($feature);
        }

        Route::group([], self::SAMPLE_MODULE.'/routes/web.php');
        $this->app->make('router')->getRoutes()->refreshNameLookups();
    }

    public function test_every_feature_gated_route_is_hidden_while_its_flags_are_off_and_reachable_when_they_are_on(): void
    {
        $routes = $this->gatedRoutes();
        $user = User::factory()->create();
        $flags = $this->app->make(FeatureFlags::class);

        $this->assertNotEmpty($routes);

        foreach ($routes as [$route, $routeFlags]) {
            foreach ($routeFlags as $flag) {
                $this->assertTrue($flags->defined($flag), sprintf('route [%s] uses the undefined feature flag [%s]', $route->uri(), $flag));
            }

            $method = $this->method($route);
            $uri = $this->uri($route);

            $this->app->make('auth')->forgetGuards();
            $this->call($method, $uri)->assertNotFound();
            $this->actingAs($user)->call($method, $uri)->assertNotFound();
        }

        foreach ($routes as [$route, $routeFlags]) {
            foreach ($routeFlags as $flag) {
                $this->enableFeature($flag);
            }

            if ($route->parameterNames() === []) {
                $status = $this->actingAs($user)->call($this->method($route), $this->uri($route))->getStatusCode();

                $this->assertNotSame(404, $status, sprintf('route [%s] must be reachable when its flags are on', $route->uri()));
            }

            foreach ($routeFlags as $flag) {
                $this->disableFeature($flag);
            }
        }
    }

    public function test_sample_the_sale_sound_is_a_flag_and_its_switch_is_a_tenant_setting(): void
    {
        $sample = ModuleManifest::fromFile(self::SAMPLE_MODULE.'/module.json');
        $settings = json_decode((string) file_get_contents(self::SAMPLE_MODULE.'/settings.schema.json'), true, 16, JSON_THROW_ON_ERROR);
        $flags = $this->app->make(FeatureFlags::class);

        $this->assertSame(['pos.sale-sound'], array_keys($sample->features));
        $this->assertIsArray($settings);
        $this->assertSame(['type' => 'boolean', 'default' => false, 'scope' => 'tenant', 'feature' => 'pos.sale-sound'], $settings['pos.sale_sound.enabled']);
        $this->assertTrue($flags->defined('pos.sale-sound'));
        $this->assertFalse($flags->defined('pos.sale_sound.enabled'));
    }

    public function test_sample_the_settings_page_exists_only_for_the_tenants_the_owner_switched_on(): void
    {
        $tenants = new FakeTenantContext(current: '1', tenants: ['1', '2']);
        $this->app->instance(TenantContext::class, $tenants);
        $user = User::factory()->create();

        $this->actingAs($user)->getJson(route('pos.settings.sale-sound'))->assertNotFound();

        $this->enableFeature('pos.sale-sound', FeatureScope::tenant('1'));

        $this->actingAs($user)->getJson(route('pos.settings.sale-sound'))
            ->assertOk()
            ->assertExactJson(['pos.sale_sound.enabled' => false]);

        $tenants->current = '2';
        $this->app->forgetScopedInstances();

        $this->actingAs($user)->getJson(route('pos.settings.sale-sound'))->assertNotFound();
    }

    /**
     * @return list<array{RoutingRoute, list<string>}>
     */
    private function gatedRoutes(): array
    {
        $gated = [];

        foreach ($this->app->make('router')->getRoutes()->getRoutes() as $route) {
            $flags = [];

            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'feature:')) {
                    array_push($flags, ...explode(',', substr($middleware, strlen('feature:'))));
                }
            }

            if ($flags !== []) {
                $gated[] = [$route, $flags];
            }
        }

        return $gated;
    }

    private function method(RoutingRoute $route): string
    {
        return array_values(array_diff($route->methods(), ['HEAD']))[0] ?? 'GET';
    }

    private function uri(RoutingRoute $route): string
    {
        return '/'.ltrim((string) preg_replace('/\{[^}]+\}/', '1', $route->uri()), '/');
    }
}

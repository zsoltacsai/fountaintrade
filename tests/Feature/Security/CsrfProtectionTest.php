<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class CsrfProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const array STATE_CHANGING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'csrf-testing');
    }

    public function test_every_state_changing_web_route_rejects_requests_without_a_token(): void
    {
        $user = User::factory()->create();
        $routes = $this->stateChangingWebRoutes();

        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $method = array_values(array_intersect($route->methods(), self::STATE_CHANGING_METHODS))[0];
            $uri = '/'.ltrim((string) preg_replace(['/\{[^}]+\?\}/', '/\{[^}]+\}/'], ['', '1'], $route->uri()), '/');

            $this->flushSession();
            $this->app['auth']->forgetGuards();

            if (! in_array('guest', $this->middlewareNames($route), true)) {
                $this->actingAs($user);
            }

            $this->call($method, $uri)->assertStatus(419);
        }
    }

    public function test_requests_with_a_valid_token_pass_the_csrf_check(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['_token' => 'known-token'])
            ->post(route('logout'), ['_token' => 'known-token'])
            ->assertRedirect(route('home'));
    }

    /**
     * @return list<RoutingRoute>
     */
    private function stateChangingWebRoutes(): array
    {
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (array_intersect($route->methods(), self::STATE_CHANGING_METHODS) === []) {
                continue;
            }

            if (! in_array('web', $route->gatherMiddleware(), true)) {
                continue;
            }

            $routes[] = $route;
        }

        return $routes;
    }

    /**
     * @return list<string>
     */
    private function middlewareNames(RoutingRoute $route): array
    {
        return array_values(array_map(
            static fn (mixed $middleware): string => explode(':', (string) $middleware)[0],
            $route->gatherMiddleware(),
        ));
    }
}

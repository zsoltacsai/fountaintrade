<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\User;
use App\Providers\RateLimitServiceProvider;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class RateLimitTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);

        Route::middleware(['web', 'throttle:api'])->get('/_test/api', fn () => ['ok' => true]);
        Route::middleware(['web', 'throttle:pos-pin'])->post('/_test/pos-pin', fn () => ['ok' => true]);
    }

    public function test_sensitive_fortify_routes_have_their_named_limiter(): void
    {
        foreach (RateLimitServiceProvider::ROUTE_LIMITERS as $name => $limiter) {
            $this->assertContains('throttle:'.$limiter, Route::getRoutes()->getByName($name)?->gatherMiddleware() ?? [], "Route [{$name}] is not throttled.");
        }

        $this->assertContains('throttle:login', Route::getRoutes()->getByName('login.store')?->gatherMiddleware() ?? []);
        $this->assertContains('throttle:invitation-accept', Route::getRoutes()->getByName('invitations.accept')?->gatherMiddleware() ?? []);
        $this->assertContains('throttle:invitation-send', Route::getRoutes()->getByName('core.invitations.store')?->gatherMiddleware() ?? []);
    }

    public function test_login_is_limited_per_email_and_ip(): void
    {
        $user = User::factory()->create();

        $this->attempt(5, fn () => $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']))
            ->assertUnprocessable();

        $this->assertLimited($this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']));

        $this->postJson(route('login.store'), ['email' => 'other@example.test', 'password' => 'wrong-password'])
            ->assertUnprocessable();
    }

    public function test_login_is_limited_per_ip_across_emails(): void
    {
        $this->attempt(20, fn (int $attempt) => $this->postJson(route('login.store'), ['email' => "user{$attempt}@example.test", 'password' => 'wrong-password']))
            ->assertUnprocessable();

        $this->assertLimited($this->postJson(route('login.store'), ['email' => 'another@example.test', 'password' => 'wrong-password']));
    }

    public function test_password_reset_requests_are_limited(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->attempt(3, fn () => $this->postJson(route('password.email'), ['email' => $user->email]))
            ->assertUnprocessable();

        $this->assertLimited($this->postJson(route('password.email'), ['email' => $user->email]));
    }

    public function test_registration_is_limited_per_ip(): void
    {
        $this->attempt(10, fn () => $this->postJson(route('register.store'), []))
            ->assertUnprocessable();

        $this->assertLimited($this->postJson(route('register.store'), []));
    }

    public function test_taxpayer_lookup_is_limited_per_ip(): void
    {
        $this->assertContains('throttle:taxpayer-lookup', Route::getRoutes()->getByName('core.registration.taxpayer-lookup')?->gatherMiddleware() ?? []);

        $this->attempt(10, fn () => $this->postJson(route('core.registration.taxpayer-lookup'), []))
            ->assertUnprocessable();

        $this->assertLimited($this->postJson(route('core.registration.taxpayer-lookup'), []));
    }

    public function test_api_is_limited_per_user(): void
    {
        $user = User::factory()->create();

        $this->attempt(60, fn () => $this->actingAs($user)->getJson('/_test/api'))->assertOk();

        $this->assertLimited($this->actingAs($user)->getJson('/_test/api'));
        $this->actingAs(User::factory()->create())->getJson('/_test/api')->assertOk();
    }

    public function test_pos_pin_attempts_are_limited(): void
    {
        $user = User::factory()->create();

        $this->attempt(5, fn () => $this->actingAs($user)->postJson('/_test/pos-pin'))->assertOk();

        $this->assertLimited($this->actingAs($user)->postJson('/_test/pos-pin'));
    }

    public function test_invitation_accept_attempts_are_limited_per_ip(): void
    {
        $this->attempt(5, fn (int $attempt) => $this->postJson(route('invitations.accept', ['token' => 'unknown-token-'.$attempt])))
            ->assertNotFound();

        $this->assertLimited($this->postJson(route('invitations.accept', ['token' => 'unknown-token-6'])));
    }

    public function test_invitation_send_attempts_are_limited_per_actor(): void
    {
        $this->enableFeature('core.invitations');
        $user = $this->memberWithRole(Tenant::create(['name' => 'Corner Shop']), SystemRole::Manager);

        $this->attempt(10, fn () => $this->actingAs($user)->postJson(route('core.invitations.store'), []))
            ->assertUnprocessable();

        $this->assertLimited($this->actingAs($user)->postJson(route('core.invitations.store'), []));
    }

    public function test_tenant_switch_is_limited_per_user(): void
    {
        $this->assertContains('throttle:tenant-switch', Route::getRoutes()->getByName('core.tenants.switch')?->gatherMiddleware() ?? []);

        $user = User::factory()->create();
        $tenant = Tenant::create(['name' => 'Corner Shop']);
        $this->joinTenant($tenant, $user, null);

        $this->attempt(10, fn () => $this->actingAs($user)->postJson(route('core.tenants.switch', ['tenant' => $tenant->id])))->assertOk();

        $this->assertLimited($this->actingAs($user)->postJson(route('core.tenants.switch', ['tenant' => $tenant->id])));
        $this->actingAs(User::factory()->create())->postJson(route('core.tenants.switch', ['tenant' => $tenant->id]))->assertNotFound();
    }

    public function test_locale_switch_is_limited_per_user(): void
    {
        $this->assertContains('throttle:locale', Route::getRoutes()->getByName('locale.update')?->gatherMiddleware() ?? []);

        $user = User::factory()->create();

        $this->attempt(30, fn () => $this->actingAs($user)->postJson(route('locale.update'), ['locale' => 'hu']))->assertOk();

        $this->assertLimited($this->actingAs($user)->postJson(route('locale.update'), ['locale' => 'en']));
        $this->assertSame('hu', $user->fresh()?->locale);
        $this->actingAs(User::factory()->create())->postJson(route('locale.update'), ['locale' => 'hu'])->assertOk();
    }

    public function test_html_rate_limit_page_has_no_internal_details(): void
    {
        $this->attempt(5, fn () => $this->post('/_test/pos-pin'));

        $response = $this->post('/_test/pos-pin');

        $response->assertTooManyRequests();
        $this->assertNoInternalDetails($response);
    }

    /**
     * @param  callable(int): TestResponse  $request
     */
    private function attempt(int $times, callable $request): TestResponse
    {
        $response = null;

        for ($attempt = 1; $attempt <= $times; $attempt++) {
            $response = $request($attempt);
            $this->assertNotSame(429, $response->getStatusCode(), "Attempt {$attempt} of {$times} was already limited.");
        }

        return $response ?? throw new \LogicException('No attempt was made.');
    }

    private function assertLimited(TestResponse $response): void
    {
        $response->assertTooManyRequests()->assertHeader('Retry-After');

        $this->assertSame(['message'], array_keys((array) $response->json()));
        $this->assertNoInternalDetails($response);
    }

    private function assertNoInternalDetails(TestResponse $response): void
    {
        $content = (string) $response->getContent();

        foreach ([base_path(), '.php', 'Exception', 'trace', 'throttle', 'Illuminate'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $content, "The 429 response leaks [{$needle}].");
        }
    }
}

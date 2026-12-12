<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ClientErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'leaky-secret-9c2e';

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(function (): void {
            Route::get('/_test/errors/401', fn () => abort(401, 'SQLSTATE leaked '.self::SECRET));
            Route::get('/_test/errors/403', fn () => abort(403));
            Route::get('/_test/errors/404', fn () => abort(404, 'Missing '.self::SECRET));
            Route::get('/_test/errors/403-message', fn () => abort(403, 'This invitation was sent to a different email address.'));
            Route::get('/_test/errors/403-policy', fn () => throw new AuthorizationException);
            Route::get('/_test/errors/404-model', fn () => throw (new ModelNotFoundException)->setModel(User::class, [self::SECRET]));
            Route::get('/_test/errors/410', fn () => abort(410, 'This invitation has expired.'));
            Route::get('/_test/errors/419', fn () => abort(419, 'CSRF '.self::SECRET));
            Route::get('/_test/errors/503', fn () => throw new HttpException(503, 'Down '.self::SECRET, null, ['Retry-After' => '90']));
            Route::middleware('throttle:2,1')->group(function (): void {
                Route::get('/_test/errors/throttled', fn () => ['ok' => true]);
                Route::post('/_test/errors/throttled', fn () => ['ok' => true]);
            });
        });
    }

    /**
     * @return iterable<string, array{string, int, string, string}>
     */
    public static function pages(): iterable
    {
        yield 'hu 401' => ['hu', 401, '/_test/errors/401', 'Bejelentkezés szükséges'];
        yield 'en 401' => ['en', 401, '/_test/errors/401', 'Sign in required'];
        yield 'hu 403' => ['hu', 403, '/_test/errors/403', 'Nincs hozzáférésed'];
        yield 'en 403' => ['en', 403, '/_test/errors/403', 'Access denied'];
        yield 'hu 403 policy' => ['hu', 403, '/_test/errors/403-policy', 'Nincs jogosultságod az oldal megnyitásához'];
        yield 'hu 404' => ['hu', 404, '/_test/errors/404', 'Az oldal nem található'];
        yield 'en 404' => ['en', 404, '/_test/errors/404', 'Page not found'];
        yield 'hu 404 model' => ['hu', 404, '/_test/errors/404-model', 'Az oldal nem található'];
        yield 'hu 410' => ['hu', 410, '/_test/errors/410', 'A hivatkozás már nem érvényes'];
        yield 'en 410' => ['en', 410, '/_test/errors/410', 'This link is no longer valid'];
        yield 'hu 419' => ['hu', 419, '/_test/errors/419', 'Az oldal lejárt'];
        yield 'en 419' => ['en', 419, '/_test/errors/419', 'Page expired'];
        yield 'hu 503' => ['hu', 503, '/_test/errors/503', 'Hamarosan újra elérhető vagyunk'];
        yield 'en 503' => ['en', 503, '/_test/errors/503', 'We will be back shortly'];
    }

    #[DataProvider('pages')]
    public function test_client_errors_render_the_branded_translated_page(string $locale, int $status, string $uri, string $title): void
    {
        $response = $this->withSession(['locale' => $locale])->get($uri);

        $response->assertStatus($status);
        $response->assertSee($title, false);
        $response->assertSee('<html lang="'.$locale.'">', false);
        $response->assertSee(config('app.name').'</span>', false);
        $response->assertSee((string) $status, false);
        $this->assertNoInternalDetails($response->getContent());
    }

    #[DataProvider('pages')]
    public function test_client_error_pages_stay_small_and_leak_nothing_in_debug_mode(string $locale, int $status, string $uri, string $title): void
    {
        config(['app.debug' => true]);

        $response = $this->withSession(['locale' => $locale])->get($uri);

        $response->assertStatus($status);
        $response->assertSee($title, false);
        $this->assertLessThan(20000, strlen((string) $response->getContent()));
        $this->assertNoInternalDetails($response->getContent());
    }

    public function test_the_unavailable_page_shows_the_support_address_without_a_reference_and_client_errors_do_not(): void
    {
        config(['platform.support_email' => 'support@vendolum.example']);

        $this->withSession(['locale' => 'en'])->get('/_test/errors/503')
            ->assertStatus(503)
            ->assertSee('mailto:support@vendolum.example?subject='.rawurlencode('Problem report'), false)
            ->assertDontSee('Reference:', false);

        foreach (['/_test/errors/403', '/_test/errors/404', '/_test/errors/419'] as $uri) {
            $this->get($uri)->assertDontSee('support@vendolum.example', false);
        }

        config(['platform.support_email' => null]);

        $this->get('/_test/errors/503')->assertStatus(503)->assertDontSee('mailto:', false);
    }

    public function test_the_page_follows_the_browser_language_on_routes_without_a_session(): void
    {
        $this->get('/_test/errors/does-not-exist', ['Accept-Language' => 'hu'])
            ->assertNotFound()
            ->assertSee('Az oldal nem található', false)
            ->assertSee('<html lang="hu">', false);

        $this->get('/_test/errors/does-not-exist', ['Accept-Language' => 'en'])
            ->assertNotFound()
            ->assertSee('Page not found', false);
    }

    public function test_an_intentional_message_is_shown_for_forbidden_and_gone_pages(): void
    {
        $this->withSession(['locale' => 'en'])->get('/_test/errors/403-message')
            ->assertForbidden()
            ->assertSee('This invitation was sent to a different email address.', false);

        $this->withSession(['locale' => 'en'])->get('/_test/errors/410')
            ->assertStatus(410)
            ->assertSee('This invitation has expired.', false);
    }

    public function test_exception_messages_are_not_shown_for_other_statuses_or_default_authorization_messages(): void
    {
        foreach (['/_test/errors/401', '/_test/errors/404', '/_test/errors/404-model', '/_test/errors/419', '/_test/errors/503', '/_test/errors/403-policy'] as $uri) {
            $content = (string) $this->withSession(['locale' => 'en'])->get($uri)->getContent();

            $this->assertStringNotContainsString(self::SECRET, $content, $uri);
            $this->assertStringNotContainsString('This action is unauthorized.', $content, $uri);
            $this->assertStringNotContainsString('No query results', $content, $uri);
        }
    }

    public function test_the_throttled_page_tells_how_long_to_wait_and_keeps_the_retry_after_header(): void
    {
        $this->withSession(['locale' => 'hu'])->get('/_test/errors/throttled')->assertOk();
        $this->withSession(['locale' => 'hu'])->get('/_test/errors/throttled')->assertOk();

        $response = $this->withSession(['locale' => 'hu'])->get('/_test/errors/throttled');

        $response->assertStatus(429);
        $response->assertSee('Túl sok kérés', false);
        $retryAfter = (int) $response->headers->get('Retry-After');
        $this->assertGreaterThanOrEqual(1, $retryAfter);
        $this->assertLessThanOrEqual(60, $retryAfter);
        $response->assertSee("Próbáld újra {$retryAfter} másodperc múlva.", false);
        $this->assertNoInternalDetails($response->getContent());
    }

    public function test_the_english_throttled_page_uses_the_singular_for_one_second(): void
    {
        $this->get('/_test/errors/throttled')->assertOk();
        $this->get('/_test/errors/throttled')->assertOk();
        $this->travel(59)->seconds();

        $this->withSession(['locale' => 'en'])->get('/_test/errors/throttled')
            ->assertStatus(429)
            ->assertSee('Try again in 1 second.', false);
    }

    public function test_an_inertia_request_gets_a_translated_toast_instead_of_the_raw_error_dialog(): void
    {
        $headers = [
            'Accept' => 'text/html, application/xhtml+xml',
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(Request::create('/')),
            'Referer' => url('/app/previous'),
        ];

        $this->withSession(['locale' => 'hu'])->post('/_test/errors/throttled', [], $headers)->assertOk();
        $this->withSession(['locale' => 'hu'])->post('/_test/errors/throttled', [], $headers)->assertOk();

        $response = $this->withSession(['locale' => 'hu'])->post('/_test/errors/throttled', [], $headers);

        $response->assertRedirect(url('/app/previous'));
        $this->assertNotSame(429, $response->getStatusCode());
        $toast = session('inertia.flash_data')['toast'] ?? [];
        $this->assertSame('error', $toast['type'] ?? null);
        $this->assertMatchesRegularExpression('/^Túl sok kérés\. Próbáld újra \d+ másodperc múlva\.$/u', (string) ($toast['message'] ?? ''));
    }

    public function test_json_requests_keep_their_json_error_responses(): void
    {
        $this->getJson('/_test/errors/throttled')->assertOk();
        $this->getJson('/_test/errors/throttled')->assertOk();

        $response = $this->getJson('/_test/errors/throttled');

        $response->assertStatus(429)->assertJsonStructure(['message']);
        $this->assertNotNull($response->headers->get('Retry-After'));
        $this->getJson('/_test/errors/403')->assertForbidden()->assertJsonStructure(['message']);
        $this->getJson('/_test/errors/does-not-exist')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_authenticated_visitors_are_offered_the_dashboard_and_guests_the_home_page(): void
    {
        $this->withSession(['locale' => 'en'])->get('/_test/errors/403')
            ->assertForbidden()
            ->assertSee('Back to the home page', false)
            ->assertDontSee('Go to the dashboard', false);

        $this->actingAs(User::factory()->create())->withSession(['locale' => 'en'])->get('/_test/errors/403')
            ->assertForbidden()
            ->assertSee('Go to the dashboard', false)
            ->assertSee(route('dashboard'), false);
    }

    public function test_the_unauthorized_page_links_to_the_login(): void
    {
        $this->withSession(['locale' => 'en'])->get('/_test/errors/401')
            ->assertStatus(401)
            ->assertSee(route('login'), false);
    }

    private function assertNoInternalDetails(?string $content): void
    {
        $content = (string) $content;

        foreach ([self::SECRET, 'SQLSTATE', base_path(), 'Symfony', 'Whoops', 'Stack trace', 'ModelNotFoundException', 'HttpException', 'AuthorizationException', '#0 '] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $content, "The error page leaks [{$needle}].");
        }
    }
}

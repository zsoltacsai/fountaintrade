<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class ErrorResponseTest extends TestCase
{
    private const string SECRET = 'leaky-secret-4b1d';

    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();

        putenv('FT_TEST_ERROR_SECRET='.self::SECRET);

        $this->logFile = storage_path('logs/error-response-test-'.uniqid().'.log');

        config([
            'app.debug' => false,
            'logging.default' => 'single',
            'logging.channels.single.path' => $this->logFile,
        ]);
        Log::forgetChannel('single');

        Route::middleware('web')->group(function (): void {
            Route::get('/_test/query-exception', fn () => DB::select(
                'select secret_column from missing_security_table where token = ?',
                [self::SECRET],
            ));
            Route::get('/_test/runtime-exception', fn () => throw new RuntimeException(
                'Cannot read '.base_path('config/secrets.php').' with key '.self::SECRET,
            ));
            Route::get('/_test/http-500', fn () => abort(500, 'SQLSTATE leaked '.self::SECRET));
        });
    }

    protected function tearDown(): void
    {
        putenv('FT_TEST_ERROR_SECRET');
        File::delete($this->logFile);

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function failures(): iterable
    {
        foreach (['query-exception', 'runtime-exception', 'http-500'] as $route) {
            yield "{$route} as json" => ["/_test/{$route}", ['Accept' => 'application/json']];
            yield "{$route} as html" => ["/_test/{$route}", ['Accept' => 'text/html']];
            yield "{$route} as inertia" => ["/_test/{$route}", ['Accept' => 'text/html, application/xhtml+xml', 'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest']];
        }
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('failures')]
    public function test_production_error_responses_hide_internal_details(string $uri, array $headers): void
    {
        if (isset($headers['X-Inertia'])) {
            $headers['X-Inertia-Version'] = (string) (new HandleInertiaRequests)->version(Request::create('/'));
        }

        $response = $this->get($uri, $headers);

        $response->assertStatus(500);
        $this->assertNoInternalDetails($response);

        $reference = $this->referenceFrom($response);
        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', $reference);

        $log = File::get($this->logFile);
        $this->assertStringContainsString($reference, $log);
        $this->assertStringNotContainsString(self::SECRET, $log);
    }

    public function test_json_error_body_contains_only_the_generic_message_and_reference(): void
    {
        $response = $this->getJson('/_test/query-exception');

        $response->assertStatus(500)->assertExactJson([
            'message' => __('errors.server'),
            'reference' => $response->json('reference'),
        ]);
    }

    public function test_client_errors_keep_their_default_responses(): void
    {
        $this->getJson('/_test/does-not-exist')
            ->assertNotFound()
            ->assertJsonMissingPath('reference');
    }

    public function test_the_server_error_page_shows_the_configured_support_address_with_the_reference(): void
    {
        config(['platform.support_email' => 'support@vendolum.example']);

        $response = $this->withSession(['locale' => 'hu'])->get('/_test/http-500', ['Accept' => 'text/html']);

        $response->assertStatus(500);
        $reference = $this->referenceFrom($response);
        $response->assertSee('support@vendolum.example', false);
        $response->assertSee('mailto:support@vendolum.example?subject='.rawurlencode('Hibabejelentés '.$reference), false);
        $this->assertNoInternalDetails($response);
    }

    public function test_the_english_page_uses_the_english_subject(): void
    {
        config(['platform.support_email' => 'support@vendolum.example']);

        $response = $this->withSession(['locale' => 'en'])->get('/_test/http-500', ['Accept' => 'text/html']);

        $response->assertStatus(500);
        $response->assertSee('mailto:support@vendolum.example?subject='.rawurlencode('Problem report '.$this->referenceFrom($response)), false);
    }

    public function test_the_address_is_percent_encoded_in_the_link_and_only_the_subject_is_a_parameter(): void
    {
        config(['platform.support_email' => 'help+pilot@vendolum.example']);

        $response = $this->get('/_test/http-500', ['Accept' => 'text/html']);

        $response->assertSee('mailto:help%2Bpilot@vendolum.example?subject=', false);
        $this->assertSame(1, substr_count((string) $response->getContent(), '?subject='));
        $this->assertStringNotContainsString('&amp;', (string) $response->getContent());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function unsafeSupportAddresses(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'not an address' => ['not-an-address'],
            'a query parameter' => ['a@vendolum.example?bcc=b@vendolum.example'],
            'a fragment' => ['a@vendolum.example#x'],
            'a comma' => ['a@vendolum.example,b@vendolum.example'],
            'a semicolon' => ['a@vendolum.example;b@vendolum.example'],
            'two addresses' => ['a@vendolum.example b@vendolum.example'],
            'a line break' => ["a@vendolum.example\r\nBcc: b@vendolum.example"],
            'a trailing line break' => ["a@vendolum.example\n"],
            'an ampersand' => ['a&b@vendolum.example'],
            'a percent sign' => ['a%40b@vendolum.example'],
            'a display name' => ['Support <a@vendolum.example>'],
            'a space' => ['a b@vendolum.example'],
            'a quoted local part' => ['"a?b"@vendolum.example'],
            'an address without a dot in the domain' => ['a@localhost'],
            'a non-string' => [['a@vendolum.example']],
        ];
    }

    #[DataProvider('unsafeSupportAddresses')]
    public function test_an_unsafe_or_invalid_support_address_is_hidden(mixed $value): void
    {
        config(['platform.support_email' => $value]);

        $this->get('/_test/http-500', ['Accept' => 'text/html'])
            ->assertStatus(500)
            ->assertDontSee('mailto:', false)
            ->assertDontSee('bcc=', false);
    }

    public function test_the_support_address_is_not_shown_on_client_error_pages_or_in_json(): void
    {
        config(['platform.support_email' => 'support@vendolum.example']);

        $this->get('/_test/does-not-exist', ['Accept' => 'text/html'])
            ->assertNotFound()
            ->assertDontSee('support@vendolum.example', false);

        $this->getJson('/_test/http-500')
            ->assertStatus(500)
            ->assertDontSee('support@vendolum.example', false);
    }

    private function assertNoInternalDetails(TestResponse $response): void
    {
        $content = (string) $response->getContent();

        foreach ([self::SECRET, 'missing_security_table', 'secret_column', 'select ', 'SQLSTATE', base_path(), '.php', 'RuntimeException', 'QueryException', '#0 ', 'trace'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $content, "The error response leaks [{$needle}].");
        }
    }

    private function referenceFrom(TestResponse $response): string
    {
        if (str_contains((string) $response->headers->get('Content-Type'), 'json')) {
            return (string) $response->json('reference');
        }

        preg_match('/<code>([0-9a-z]{26})<\/code>/', (string) $response->getContent(), $matches);

        return $matches[1] ?? '';
    }
}

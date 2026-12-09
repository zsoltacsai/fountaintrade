<?php

declare(strict_types=1);

namespace Tests\Feature\ErrorReporting;

use App\ErrorReporting\ErrorReporter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class ErrorReporterTest extends TestCase
{
    private const string DSN = 'https://publickey@errors.example.test/5';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'error-reporting.dsn' => self::DSN,
            'error-reporting.sample_rate' => 1.0,
            'error-reporting.dedupe_seconds' => 60,
            'error-reporting.environment' => 'testing',
            'error-reporting.release' => '2.3.4',
        ]);
        $this->app->forgetInstance(ErrorReporter::class);
    }

    public function test_nothing_is_sent_without_a_dsn(): void
    {
        config(['error-reporting.dsn' => null]);
        $this->app->forgetInstance(ErrorReporter::class);
        Http::fake();

        $reporter = $this->app->make(ErrorReporter::class);
        $reporter->capture(new RuntimeException('boom'));

        $this->assertFalse($reporter->enabled());
        Http::assertNothingSent();
    }

    public function test_nothing_is_sent_with_an_invalid_dsn_or_a_zero_sample_rate(): void
    {
        Http::fake();

        config(['error-reporting.dsn' => 'http://key@errors.example.test/5']);
        $this->app->forgetInstance(ErrorReporter::class);
        $this->app->make(ErrorReporter::class)->capture(new RuntimeException('boom'));

        config(['error-reporting.dsn' => self::DSN, 'error-reporting.sample_rate' => 0.0]);
        $this->app->forgetInstance(ErrorReporter::class);
        $this->app->make(ErrorReporter::class)->capture(new RuntimeException('boom'));

        Http::assertNothingSent();
    }

    public function test_an_exception_is_sent_as_an_envelope_with_the_public_key(): void
    {
        Http::fake(['errors.example.test/*' => Http::response(['id' => 'x'], 200)]);

        $this->app->make(ErrorReporter::class)->capture(new RuntimeException('Something broke'));

        Http::assertSent(function (HttpRequest $request): bool {
            $lines = explode("\n", trim($request->body()));

            return $request->url() === 'https://errors.example.test/api/5/envelope/'
                && str_contains($request->header('X-Sentry-Auth')[0], 'sentry_key=publickey')
                && count($lines) === 3
                && json_decode($lines[1], true) === ['type' => 'event']
                && json_decode($lines[2], true)['exception']['values'][0]['type'] === RuntimeException::class
                && json_decode($lines[2], true)['release'] === '2.3.4'
                && json_decode($lines[2], true)['environment'] === 'testing';
        });
    }

    public function test_personal_data_never_reaches_the_payload(): void
    {
        Http::fake();

        $exception = new RuntimeException('Duplicate entry "customer@example.com" for key users_email; password=hunter2secret; token=abcDEF1234567890; from 203.0.113.77 phone +36 30 123 4567 Bearer abc.def.ghi');

        $this->app->make(ErrorReporter::class)->capture($exception);

        Http::assertSent(function (HttpRequest $request): bool {
            $body = $request->body();

            foreach (['customer@example.com', 'hunter2secret', 'abcDEF1234567890', '203.0.113.77', '+36 30 123 4567', 'abc.def.ghi'] as $secret) {
                if (str_contains($body, $secret)) {
                    return false;
                }
            }

            return str_contains($body, '[EMAIL]') && str_contains($body, '[IP]');
        });
    }

    public function test_the_same_failure_is_sent_once_within_the_dedupe_window(): void
    {
        Http::fake();
        $reporter = $this->app->make(ErrorReporter::class);

        $throw = static fn (): RuntimeException => new RuntimeException('same place');

        $reporter->capture($throw());
        $reporter->capture($throw());

        Http::assertSentCount(1);
    }

    public function test_a_failing_service_never_breaks_the_application(): void
    {
        Http::fake(['errors.example.test/*' => Http::response('down', 500)]);
        $reporter = $this->app->make(ErrorReporter::class);

        $reporter->capture(new RuntimeException('first'));

        Http::fake(fn () => throw new ConnectionException('timeout'));

        $reporter->capture(new RuntimeException('second'));

        $this->assertTrue($reporter->enabled());
    }

    public function test_the_test_command_reports_success(): void
    {
        Http::fake(['errors.example.test/*' => Http::response([], 200)]);

        $this->artisan('error-reporting:test')->expectsOutputToContain('accepted')->assertSuccessful();
    }

    public function test_the_test_command_fails_when_the_service_rejects_the_event(): void
    {
        Http::fake(['errors.example.test/*' => Http::response('no', 403)]);

        $this->artisan('error-reporting:test')->expectsOutputToContain('HTTP 403')->assertFailed();
    }

    public function test_the_test_command_fails_when_reporting_is_off(): void
    {
        config(['error-reporting.dsn' => null]);
        $this->app->forgetInstance(ErrorReporter::class);

        $this->artisan('error-reporting:test')->expectsOutputToContain('off')->assertFailed();
    }
}

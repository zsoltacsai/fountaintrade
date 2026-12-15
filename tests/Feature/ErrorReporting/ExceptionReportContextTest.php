<?php

declare(strict_types=1);

namespace Tests\Feature\ErrorReporting;

use App\Exceptions\ExceptionReportContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;

final class ExceptionReportContextTest extends TestCase
{
    public function test_the_logged_path_is_the_route_template_so_a_url_token_never_reaches_the_log(): void
    {
        $this->runningAsWebRequest();
        $request = Request::create('/invitations/s3cr3t-token-value', 'GET');
        $route = new Route('GET', 'invitations/{token}', static fn (): null => null);
        $route->bind($request);
        $request->setRouteResolver(static fn (): Route => $route);
        $this->app->instance('request', $request);

        $context = $this->app->make(ExceptionReportContext::class)(new RuntimeException('boom'));

        $this->assertSame('/invitations/{token}', $context['request']['path']);
        $this->assertStringNotContainsString('s3cr3t-token-value', (string) json_encode($context));
    }

    public function test_an_unrouted_request_does_not_log_the_raw_path(): void
    {
        $this->runningAsWebRequest();
        $this->app->instance('request', Request::create('/reset-password/another-secret-token', 'GET'));

        $context = $this->app->make(ExceptionReportContext::class)(new RuntimeException('boom'));

        $this->assertSame('/unrouted', $context['request']['path']);
        $this->assertStringNotContainsString('another-secret-token', (string) json_encode($context));
    }

    private function runningAsWebRequest(): void
    {
        $property = new ReflectionProperty($this->app, 'isRunningInConsole');
        $property->setValue($this->app, false);
    }
}

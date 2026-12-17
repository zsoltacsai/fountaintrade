<?php

use App\ErrorReporting\ErrorReporter;
use App\Exceptions\ConcealInternalErrors;
use App\Exceptions\ExceptionReportContext;
use App\Exceptions\RenderClientErrors;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureConcealedPlatformAdministrator;
use App\Http\Middleware\EnsurePlatformAdministrator;
use App\Http\Middleware\EnsurePlatformTwoFactor;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LimitHeavyRequests;
use App\Http\Middleware\RestrictToInternalNetwork;
use App\Http\Middleware\SetLocale;
use App\Monitoring\ExceptionCounter;
use App\Providers\RateLimitServiceProvider;
use App\Security\SensitiveInput;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(RestrictToInternalNetwork::class)->group(__DIR__.'/../routes/health.php');

            Route::group([], __DIR__.'/../routes/webhooks.php');

            RateLimitServiceProvider::attachToRoutes(Route::getRoutes());
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AddSecurityHeaders::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'heavy' => LimitHeavyRequests::class,
            'platform' => EnsurePlatformAdministrator::class,
            'platform.concealed' => EnsureConcealedPlatformAdministrator::class,
            'platform.2fa' => EnsurePlatformTwoFactor::class,
        ]);

        $middleware->web(append: [
            AuthenticateSession::class,
            HandleAppearance::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontFlash(SensitiveInput::DONT_FLASH);

        $exceptions->stopIgnoring(HttpException::class);
        $exceptions->dontReportWhen(
            fn (Throwable $exception): bool => $exception instanceof HttpExceptionInterface
                && ($exception->getStatusCode() < 500 || $exception->getStatusCode() === 503),
        );

        $exceptions->report(function (Throwable $exception): void {
            app(ExceptionCounter::class)->record($exception);
            app(ErrorReporter::class)->capture($exception);
        });

        $exceptions->context(fn (Throwable $exception): array => app(ExceptionReportContext::class)($exception));

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $response = app(RenderClientErrors::class)($response, $exception, $request);

            return app(ConcealInternalErrors::class)($response, $exception, $request);
        });
    })->create();

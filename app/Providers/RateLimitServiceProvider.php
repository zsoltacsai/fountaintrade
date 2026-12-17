<?php

declare(strict_types=1);

namespace App\Providers;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollectionInterface;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use LogicException;

class RateLimitServiceProvider extends ServiceProvider
{
    /**
     * @var array<string, string>
     */
    public const array ROUTE_LIMITERS = [
        'password.email' => 'password-reset',
        'password.update' => 'password-reset',
        'register.store' => 'registration',
    ];

    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by(self::emailKey($request).'|'.$request->ip()),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('two-factor', fn (Request $request): Limit => Limit::perMinute(5)
            ->by((string) $request->session()->get('login.id')));

        RateLimiter::for('passkeys', fn (Request $request): Limit => Limit::perMinute(10)
            ->by(($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip()));

        RateLimiter::for('password-reset', fn (Request $request): array => [
            Limit::perMinute(3)->by('email:'.self::emailKey($request).'|'.$request->ip()),
            Limit::perHour(20)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('registration', fn (Request $request): Limit => Limit::perHour(10)
            ->by('ip:'.$request->ip()));

        RateLimiter::for('taxpayer-lookup', fn (Request $request): Limit => Limit::perMinute(10)
            ->by('ip:'.$request->ip()));

        RateLimiter::for('consent', fn (Request $request): Limit => Limit::perMinute(20)
            ->by('ip:'.$request->ip()));

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by(self::actorKey($request)));

        RateLimiter::for('pos-pin', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(self::actorKey($request)));

        RateLimiter::for('invitation-accept', fn (Request $request): Limit => Limit::perMinute(5)
            ->by('ip:'.$request->ip()));

        RateLimiter::for('invitation-send', fn (Request $request): Limit => Limit::perMinute(10)
            ->by(self::actorKey($request)));

        RateLimiter::for('tenant-switch', fn (Request $request): Limit => Limit::perMinute(10)
            ->by(self::actorKey($request)));

        RateLimiter::for('locale', fn (Request $request): Limit => Limit::perMinute(30)
            ->by(self::actorKey($request)));

        RateLimiter::for('nav-sandbox', fn (Request $request): Limit => Limit::perMinute(10)
            ->by(self::actorKey($request)));

        RateLimiter::for('resend-webhook', fn (Request $request): Limit => Limit::perMinute(300)
            ->by('ip:'.$request->ip()));

        RateLimiter::for('receipt', fn (Request $request): Limit => Limit::perMinute(60)
            ->by('ip:'.$request->ip()));

        RateLimiter::for('import-upload', fn (Request $request): array => [
            Limit::perHour(10)->by(self::actorKey($request)),
            Limit::perHour(30)->by('tenant:'.(app(TenantContext::class)->currentTenantId() ?? 'none')),
        ]);

        RateLimiter::for('import-start', fn (Request $request): Limit => Limit::perHour(10)
            ->by(self::actorKey($request)));

        RateLimiter::for('import-process', fn (Request $request): Limit => Limit::perHour(60)
            ->by(self::actorKey($request)));

        RateLimiter::for('import-download', fn (Request $request): Limit => Limit::perHour(30)
            ->by(self::actorKey($request)));
    }

    public static function attachToRoutes(RouteCollectionInterface $routes): void
    {
        $routes->refreshNameLookups();

        foreach (self::ROUTE_LIMITERS as $name => $limiter) {
            $route = $routes->getByName($name);

            if ($route === null) {
                throw new LogicException("Rate-limited route [{$name}] is not registered.");
            }

            $route->middleware('throttle:'.$limiter);
        }
    }

    private static function emailKey(Request $request): string
    {
        return Str::transliterate(Str::lower((string) $request->input(Fortify::username())));
    }

    private static function actorKey(Request $request): string
    {
        $userId = $request->user()?->getAuthIdentifier();

        return $userId !== null ? 'user:'.$userId : 'ip:'.$request->ip();
    }
}

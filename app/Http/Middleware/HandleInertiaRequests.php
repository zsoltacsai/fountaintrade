<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\I18n\LocaleData;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'permissions' => static function () use ($request): array {
                    $user = $request->user();

                    return $user instanceof Authenticatable ? app(TenantPermissions::class)->permissionsFor($user) : [];
                },
            ],
            'platformAdmin' => static function () use ($request): bool {
                $user = $request->user();

                return $user instanceof Authenticatable && app(PlatformAdministration::class)->isAdministrator($user);
            },
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'publicPage' => static function () use ($request): ?string {
                $name = $request->route()?->getName();

                if (! is_string($name)) {
                    return null;
                }

                $page = str_starts_with($name, 'localized.') ? substr($name, strlen('localized.')) : $name;

                return in_array($page, ['home', 'terms', 'privacy', 'dpa'], true) ? $page : null;
            },
            'features' => fn (): array => app(FeatureFlags::class)->enabled(),
            'consent' => [
                'policyVersion' => (string) config('core_privacy.policy_version'),
                'categories' => ConsentCategory::values(),
            ],
            'i18n' => function (): array {
                $locales = app(LocaleRegistry::class);
                $activeCode = app()->getLocale();
                $active = $locales->find($activeCode) ?? $locales->get($locales->defaultLocale());

                return [
                    'locale' => $active->code,
                    'fallbackLocale' => $locales->fallbackLocale(),
                    'intlLocale' => $active->intlLocale,
                    'currency' => (string) config("locales.supported.{$active->code}.currency", 'EUR'),
                    'locales' => array_values(array_map(
                        static fn (LocaleData $locale): array => $locale->toArray(),
                        $locales->all(),
                    )),
                ];
            },
        ];
    }
}

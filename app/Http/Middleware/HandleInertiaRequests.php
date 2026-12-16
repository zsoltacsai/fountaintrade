<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\ModuleManager;
use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Authorization\TwoFactorRequirement;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\I18n\LocaleData;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\Legal\DpaAcceptances;
use FountainTrade\Core\Contracts\Notifications\NotificationInbox;
use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use FountainTrade\Core\Contracts\Privacy\ConsentState;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDefaultCountry;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Laravel\Fortify\Features;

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
            'twoFactor' => static function () use ($request): ?array {
                $user = $request->user();

                if (! $user instanceof User || ! Features::canManageTwoFactorAuthentication()) {
                    return null;
                }

                return [
                    'enabled' => $user->hasEnabledTwoFactorAuthentication(),
                    'required' => app(TwoFactorRequirement::class)->isRequiredFor($user),
                    'setupUrl' => route('security.edit', ['setup' => 1], absolute: false),
                ];
            },
            'platformAdmin' => static function () use ($request): bool {
                $user = $request->user();

                return $user instanceof Authenticatable && app(PlatformAdministration::class)->isAdministrator($user);
            },
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'features' => fn (): array => array_values(array_diff(
                app(FeatureFlags::class)->enabled(),
                app(ModuleManager::class)->hiddenFeatures(),
            )),
            'unreadNotifications' => static function () use ($request): int {
                $user = $request->user();

                if (! $user instanceof User || ! app(FeatureFlags::class)->active('core.notifications')) {
                    return 0;
                }

                return app(NotificationInbox::class)->unreadCount($user);
            },
            'defaultCountry' => static function () use ($request): ?string {
                if (! $request->user() instanceof User || app(TenantContext::class)->currentTenantId() === null) {
                    return null;
                }

                return app(TenantDefaultCountry::class)->current();
            },
            'dpaBanner' => static function () use ($request): ?array {
                $user = $request->user();
                $tenantId = app(TenantContext::class)->currentTenantId();

                if (! $user instanceof User || $tenantId === null || ! ctype_digit($tenantId)) {
                    return null;
                }

                if (! app(FeatureFlags::class)->active('core.tenant-settings') || ! app(TenantPermissions::class)->hasRole($user, SystemRole::Owner)) {
                    return null;
                }

                $acceptances = app(DpaAcceptances::class);

                return $acceptances->isCurrent((int) $tenantId) ? null : ['version' => $acceptances->currentVersion()];
            },
            'consent' => [
                'policyVersion' => (string) config('core_privacy.policy_version'),
                'categories' => ConsentCategory::values(),
                'decision' => static function () use ($request): array {
                    $decision = app(ConsentState::class)->decision($request);

                    return [
                        'decided' => $decision->decided(),
                        'categories' => $decision->categories,
                        'decidedAt' => $decision->decidedAt?->toIso8601String(),
                        'globalPrivacyControl' => $decision->globalPrivacyControl,
                    ];
                },
            ],
            'i18n' => function (): array {
                $locales = app(LocaleRegistry::class);
                $activeCode = app()->getLocale();
                $active = $locales->find($activeCode) ?? $locales->get($locales->defaultLocale());

                return [
                    'locale' => $active->code,
                    'fallbackLocale' => $locales->fallbackLocale(),
                    'intlLocale' => $active->intlLocale,
                    'locales' => array_values(array_map(
                        static fn (LocaleData $locale): array => $locale->toArray(),
                        $locales->all(),
                    )),
                ];
            },
        ];
    }
}

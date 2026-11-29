<?php

declare(strict_types=1);

namespace FountainTrade\Core\I18n;

use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final readonly class RequestLocaleResolver implements LocaleResolver
{
    public const int TENANT_LOCALE_TTL = 600;

    public function __construct(
        private LocaleRegistry $locales,
        private TenantContext $tenantContext,
        private CountryRepository $countries,
        private Cache $cache,
    ) {}

    public static function tenantCacheKey(int|string $tenantId): string
    {
        return 'core:i18n:tenant-locale:'.$tenantId;
    }

    public function resolve(Request $request): string
    {
        $routeLocale = $request->route('locale');

        if (is_string($routeLocale) && $this->locales->isSupported($routeLocale)) {
            return $routeLocale;
        }

        $userLocale = $this->userLocale($request);

        if ($userLocale !== null && $this->locales->isSupported($userLocale)) {
            return $userLocale;
        }

        if ($request->hasSession()) {
            $sessionLocale = $request->session()->get('locale');

            if (is_string($sessionLocale) && $this->locales->isSupported($sessionLocale)) {
                return $sessionLocale;
            }
        }

        $tenantId = $this->tenantContext->currentTenantId();
        $tenantLocale = $tenantId === null ? null : $this->forTenant($tenantId);

        if ($tenantLocale !== null) {
            return $tenantLocale;
        }

        $headerLocale = $this->negotiateAcceptLanguage((string) $request->header('Accept-Language', ''));

        if ($headerLocale !== null) {
            return $headerLocale;
        }

        return $this->locales->defaultLocale();
    }

    private function userLocale(Request $request): ?string
    {
        $user = $request->user();

        if (! $user instanceof Model) {
            return null;
        }

        $locale = $user->getAttribute('locale');

        return is_string($locale) && $locale !== '' ? $locale : null;
    }

    public function forTenant(string $tenantId): ?string
    {
        if (! ctype_digit($tenantId)) {
            return null;
        }

        $locale = $this->cache->remember(
            self::tenantCacheKey($tenantId),
            self::TENANT_LOCALE_TTL,
            fn (): string => $this->lookupTenantLocale((int) $tenantId) ?? '',
        );

        return $locale !== '' && $this->locales->isSupported($locale) ? $locale : null;
    }

    private function lookupTenantLocale(int $tenantId): ?string
    {
        $tenant = Tenant::query()->find($tenantId);

        if ($tenant === null) {
            return null;
        }

        $settingsLocale = is_array($tenant->settings) ? ($tenant->settings['locale'] ?? null) : null;

        if (is_string($settingsLocale) && $this->locales->isSupported($settingsLocale)) {
            return $settingsLocale;
        }

        $country = $this->countries->find($tenant->country_code);

        return $country?->defaultLocale;
    }

    private function negotiateAcceptLanguage(string $header): ?string
    {
        if (trim($header) === '') {
            return null;
        }

        $candidates = [];
        $order = 0;

        foreach (explode(',', $header) as $part) {
            $segments = explode(';', trim($part));
            $tag = strtolower(trim($segments[0]));

            if ($tag === '' || $tag === '*') {
                continue;
            }

            $quality = 1.0;

            foreach (array_slice($segments, 1) as $param) {
                $param = trim($param);

                if (str_starts_with(strtolower($param), 'q=')) {
                    $value = substr($param, 2);

                    if (is_numeric($value)) {
                        $quality = max(0.0, min(1.0, (float) $value));
                    }
                }
            }

            if ($quality <= 0.0) {
                continue;
            }

            $candidates[] = [
                'tag' => $tag,
                'quality' => $quality,
                'order' => $order++,
            ];
        }

        usort($candidates, static function (array $left, array $right): int {
            $cmp = $right['quality'] <=> $left['quality'];

            return $cmp !== 0 ? $cmp : ($left['order'] <=> $right['order']);
        });

        foreach ($candidates as $candidate) {
            $tag = $candidate['tag'];

            if ($this->locales->isSupported($tag)) {
                return $tag;
            }

            $primary = explode('-', str_replace('_', '-', $tag))[0];

            if ($primary !== '' && $this->locales->isSupported($primary)) {
                return $primary;
            }
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Core\I18n;

use FountainTrade\Core\Contracts\I18n\LocaleData;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\I18n\UnsupportedLocale;

final class ConfigLocaleRegistry implements LocaleRegistry
{
    /** @var array<string, LocaleData>|null */
    private ?array $locales = null;

    public function supportedCodes(): array
    {
        return array_keys($this->all());
    }

    public function isSupported(string $locale): bool
    {
        return array_key_exists($locale, $this->all());
    }

    public function defaultLocale(): string
    {
        $configured = config('locales.default', config('app.locale', 'en'));

        if (is_string($configured) && $this->isSupported($configured)) {
            return $configured;
        }

        return $this->fallbackLocale();
    }

    public function fallbackLocale(): string
    {
        $configured = config('locales.fallback', config('app.fallback_locale', 'en'));

        if (is_string($configured) && $this->isSupported($configured)) {
            return $configured;
        }

        $codes = $this->supportedCodes();

        return $codes[0] ?? 'en';
    }

    public function all(): array
    {
        if ($this->locales !== null) {
            return $this->locales;
        }

        $configured = config('locales.supported', []);
        $result = [];

        if (! is_array($configured)) {
            return $this->locales = [];
        }

        foreach ($configured as $code => $entry) {
            if (! is_string($code) || $code === '' || ! is_array($entry)) {
                continue;
            }

            $numberFormat = is_array($entry['number_format'] ?? null) ? $entry['number_format'] : [];

            $result[$code] = new LocaleData(
                code: $code,
                name: is_string($entry['name'] ?? null) ? $entry['name'] : $code,
                nativeName: is_string($entry['native_name'] ?? null) ? $entry['native_name'] : $code,
                intlLocale: is_string($entry['intl'] ?? null) ? $entry['intl'] : $code,
                direction: is_string($entry['direction'] ?? null) ? $entry['direction'] : 'ltr',
                dateFormat: is_string($entry['date_format'] ?? null) ? $entry['date_format'] : 'y-MM-dd',
                decimalSeparator: is_string($numberFormat['decimal_separator'] ?? null) ? $numberFormat['decimal_separator'] : '.',
                thousandsSeparator: is_string($numberFormat['thousands_separator'] ?? null) ? $numberFormat['thousands_separator'] : ',',
            );
        }

        return $this->locales = $result;
    }

    public function get(string $locale): LocaleData
    {
        return $this->find($locale) ?? throw UnsupportedLocale::code($locale);
    }

    public function find(string $locale): ?LocaleData
    {
        return $this->all()[$locale] ?? null;
    }
}

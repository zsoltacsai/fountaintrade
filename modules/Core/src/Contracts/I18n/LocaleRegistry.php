<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\I18n;

interface LocaleRegistry
{
    /**
     * @return list<string>
     */
    public function supportedCodes(): array;

    public function isSupported(string $locale): bool;

    public function defaultLocale(): string;

    public function fallbackLocale(): string;

    /**
     * @return array<string, LocaleData>
     */
    public function all(): array;

    public function get(string $locale): LocaleData;

    public function find(string $locale): ?LocaleData;
}

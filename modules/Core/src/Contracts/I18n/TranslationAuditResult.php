<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\I18n;

final readonly class TranslationAuditResult
{
    /**
     * @param  list<string>  $locales
     * @param  array<string, list<string>>  $missingByLocale
     * @param  list<string>  $untranslatedReferences
     */
    public function __construct(
        public array $locales,
        public int $totalKeys,
        public array $missingByLocale,
        public array $untranslatedReferences = [],
    ) {}

    public function isValid(): bool
    {
        foreach ($this->missingByLocale as $keys) {
            if ($keys !== []) {
                return false;
            }
        }

        return $this->untranslatedReferences === [];
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\I18n;

final readonly class TranslationAuditResult
{
    /**
     * @param  list<string>  $locales
     * @param  array<string, list<string>>  $missingByLocale
     * @param  list<string>  $untranslatedReferences
     * @param  array<string, list<string>>  $emptyByLocale
     * @param  array<string, array<string, list<string>>>  $placeholderMismatches
     * @param  list<string>  $unusedKeys
     * @param  array<string, list<string>>  $formalAddressByLocale
     */
    public function __construct(
        public array $locales,
        public int $totalKeys,
        public array $missingByLocale,
        public array $untranslatedReferences = [],
        public array $emptyByLocale = [],
        public array $placeholderMismatches = [],
        public array $unusedKeys = [],
        public array $formalAddressByLocale = [],
    ) {}

    public function isValid(): bool
    {
        foreach ([$this->missingByLocale, $this->emptyByLocale] as $byLocale) {
            foreach ($byLocale as $keys) {
                if ($keys !== []) {
                    return false;
                }
            }
        }

        return $this->untranslatedReferences === []
            && $this->placeholderMismatches === []
            && $this->unusedKeys === []
            && $this->formalAddressByLocale === [];
    }
}

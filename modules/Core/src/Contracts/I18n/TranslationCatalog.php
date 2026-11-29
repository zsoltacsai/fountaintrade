<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\I18n;

interface TranslationCatalog
{
    /**
     * @return array<string, string>
     */
    public function messagesForLocale(string $locale): array;

    /**
     * @param  list<string>  $locales
     */
    public function audit(array $locales = []): TranslationAuditResult;
}

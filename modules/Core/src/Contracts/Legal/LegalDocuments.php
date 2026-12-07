<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Legal;

interface LegalDocuments
{
    /**
     * @param  array<string, string>  $variables
     */
    public function find(string $key, string $locale, array $variables = []): ?LegalDocument;

    /**
     * @param  array<string, string>  $variables
     */
    public function findAnnex(string $key, string $annex, string $locale, array $variables = []): ?LegalDocument;

    /**
     * @return list<string>
     */
    public function keys(): array;
}

<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Legal;

interface LegalDocuments
{
    public function find(string $key, string $locale): ?LegalDocument;

    /**
     * @return list<string>
     */
    public function keys(): array;
}

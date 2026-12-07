<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Legal;

interface DataProcessingAgreement
{
    public function forTenant(int $tenantId, string $locale): ?LegalDocument;

    public function forPublic(string $locale): ?LegalDocument;

    public function annexKeyForTenant(int $tenantId): string;
}

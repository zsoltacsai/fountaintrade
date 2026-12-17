<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

interface LegacyProviderPolicy
{
    public function isLegacy(string $providerCode): bool;

    public function hiddenForCurrentTenant(): bool;

    public function selectable(string $providerCode): bool;
}

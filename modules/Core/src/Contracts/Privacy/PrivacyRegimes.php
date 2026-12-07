<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface PrivacyRegimes
{
    public function forCountry(string $countryCode, ?string $usState = null): PrivacyRegime;

    public function forTenant(int $tenantId): PrivacyRegime;

    public function forCurrentTenant(): PrivacyRegime;

    /**
     * @return list<PrivacyRegimeKey>
     */
    public function keys(): array;
}

<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Invoices;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class TaxTreatmentResolver
{
    private const array EU = ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE'];

    public function __construct(private ConfigRepository $config) {}

    public function resolve(string $customerCountry, bool $isTaxable, ?string $customerVatId, ?string $viesRef): TaxDecision
    {
        $country = strtoupper($customerCountry);
        $homeCountry = strtoupper((string) $this->config->get('billing.tax.platform_country', 'HU'));
        $vatId = $customerVatId === null || $customerVatId === '' ? null : $customerVatId;

        if ($country === $homeCountry) {
            return $this->domestic($country, $vatId);
        }

        if (in_array($country, self::EU, true)) {
            if ($isTaxable && $vatId !== null && $viesRef !== null && $viesRef !== '') {
                return new TaxDecision(TaxTreatment::ReverseCharge, 0, $country, $vatId, $viesRef);
            }

            return new TaxDecision(TaxTreatment::EuReview, 0, $country, $vatId, null, $isTaxable && $vatId !== null ? 'eu_vat_id_unverified' : 'eu_rate_unresolved');
        }

        return new TaxDecision(TaxTreatment::OutOfScope, 0, $country, $vatId, null);
    }

    private function domestic(string $country, ?string $vatId): TaxDecision
    {
        if ($this->config->get('billing.platform_vat_status', 'aam') === 'vat_registered') {
            return new TaxDecision(TaxTreatment::Domestic, $this->rate(), $country, $vatId, null);
        }

        return new TaxDecision(TaxTreatment::Aam, 0, $country, $vatId, null);
    }

    private function rate(): int
    {
        $rate = $this->config->get('billing.tax.default_rate_basis_points', 2700);

        return is_int($rate) && $rate >= 0 ? $rate : 2700;
    }
}

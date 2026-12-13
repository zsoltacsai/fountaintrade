<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\Country\DuplicateCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use Illuminate\Contracts\Container\Container;

final readonly class TaggedInvoiceCountryProfileRegistry implements InvoiceCountryProfileRegistry
{
    public function __construct(private Container $container) {}

    public function find(string $countryCode): ?InvoiceCountryProfile
    {
        return $this->profiles()[mb_strtoupper($countryCode)] ?? null;
    }

    /**
     * @return list<InvoiceCountryProfile>
     */
    public function all(): array
    {
        return array_values($this->profiles());
    }

    /**
     * @return array<string, InvoiceCountryProfile>
     */
    private function profiles(): array
    {
        $profiles = [];

        foreach ($this->container->tagged(InvoiceCountryProfile::TAG) as $profile) {
            if (! $profile instanceof InvoiceCountryProfile) {
                continue;
            }

            $code = $profile->countryCode();

            if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
                throw DuplicateCountryProfile::invalidCountryCode($code);
            }

            if (isset($profiles[$code])) {
                throw DuplicateCountryProfile::forCountry($code);
            }

            $profiles[$code] = $profile;
        }

        ksort($profiles);

        return $profiles;
    }
}

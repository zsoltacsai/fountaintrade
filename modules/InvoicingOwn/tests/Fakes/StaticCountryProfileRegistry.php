<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Fakes;

use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;

final readonly class StaticCountryProfileRegistry implements InvoiceCountryProfileRegistry
{
    /**
     * @param  list<InvoiceCountryProfile>  $profiles
     */
    public function __construct(private array $profiles) {}

    public function find(string $countryCode): ?InvoiceCountryProfile
    {
        foreach ($this->profiles as $profile) {
            if ($profile->countryCode() === mb_strtoupper($countryCode)) {
                return $profile;
            }
        }

        return null;
    }

    public function all(): array
    {
        return $this->profiles;
    }
}

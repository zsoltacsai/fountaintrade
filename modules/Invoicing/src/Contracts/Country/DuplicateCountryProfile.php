<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use LogicException;

final class DuplicateCountryProfile extends LogicException
{
    public static function forCountry(string $countryCode): self
    {
        return new self(sprintf('More than one invoice country profile is registered for %s.', $countryCode));
    }

    public static function invalidCountryCode(string $countryCode): self
    {
        return new self(sprintf('Invoice country profile country code "%s" is invalid.', $countryCode));
    }
}

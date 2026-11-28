<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Vat;

use DateTimeInterface;
use InvalidArgumentException;

final class VatRateNotFound extends InvalidArgumentException
{
    public static function forCountryAndCode(string $countryCode, string $rateCode, DateTimeInterface $date): self
    {
        return new self(sprintf(
            'No active VAT rate [%s] found for country [%s] on [%s].',
            $rateCode,
            $countryCode,
            $date->format('Y-m-d'),
        ));
    }
}

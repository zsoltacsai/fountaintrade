<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;

final readonly class NavTaxpayerId
{
    public static function fromCredentials(NavTechnicalUserCredentials $credentials): ?string
    {
        return self::fromTaxNumber((string) $credentials->secret('tax_number'));
    }

    public static function fromTaxNumber(string $taxNumber): ?string
    {
        $digits = preg_replace('/\D+/', '', $taxNumber);

        return is_string($digits) && strlen($digits) >= 8 ? substr($digits, 0, 8) : null;
    }
}

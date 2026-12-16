<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavSoftware
{
    public function __construct(
        public string $id,
        public string $name,
        public string $operation,
        public string $mainVersion,
        public string $devName,
        public string $devContact,
        public ?string $countryCode,
        public ?string $taxNumber,
    ) {}

    public static function fromConfig(): self
    {
        $software = (array) config('invoicing.nav.software');
        $country = self::optional($software['country_code'] ?? null);
        $taxNumber = self::optional($software['tax_number'] ?? null);

        return new self(
            id: self::text($software['id'] ?? null),
            name: self::text($software['name'] ?? null),
            operation: self::text($software['operation'] ?? null),
            mainVersion: self::text($software['main_version'] ?? null),
            devName: self::text($software['dev_name'] ?? null),
            devContact: self::text($software['dev_contact'] ?? null),
            countryCode: $country,
            taxNumber: $country === null ? null : $taxNumber,
        );
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function optional(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}

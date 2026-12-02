<?php

declare(strict_types=1);

namespace FountainTrade\Core\Database\Seeders;

use FountainTrade\Core\Contracts\Countries\CapabilityLevel;
use FountainTrade\Core\Models\Country;
use FountainTrade\Core\Models\VatRate;
use Illuminate\Database\Seeder;

final class CountryVatSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedCountries();
        $this->seedVatRates();
    }

    private function seedCountries(): void
    {
        foreach (self::countries() as $country) {
            Country::query()->updateOrCreate(
                ['code' => $country['code']],
                $country,
            );
        }
    }

    private function seedVatRates(): void
    {
        foreach (self::vatRates() as $rate) {
            VatRate::query()->updateOrCreate(
                [
                    'country_code' => $rate['country_code'],
                    'code' => $rate['code'],
                    'valid_from' => $rate['valid_from'],
                ],
                [...$rate, 'treatment' => self::treatment($rate['country_code'], $rate['code'])],
            );
        }
    }

    /**
     * @return list<array{
     *     code: string,
     *     name_hu: string,
     *     name_en: string,
     *     default_currency: string,
     *     default_locale: string,
     *     default_timezone: string,
     *     capability_level: string,
     *     tax_id_format: array<string, mixed>,
     *     address_format: array<string, mixed>
     * }>
     */
    public static function countries(): array
    {
        return [
            self::euCountry('AT', 'Ausztria', 'Austria', 'EUR', 'de', 'Europe/Vienna', '^ATU\d{8}$', 'ATU12345678', '^\d{4}$'),
            self::euCountry('BE', 'Belgium', 'Belgium', 'EUR', 'nl', 'Europe/Brussels', '^BE0\d{9}$', 'BE0123456789', '^\d{4}$'),
            self::euCountry('BG', 'Bulgária', 'Bulgaria', 'EUR', 'bg', 'Europe/Sofia', '^BG\d{9,10}$', 'BG123456789', '^\d{4}$'),
            self::euCountry('CY', 'Ciprus', 'Cyprus', 'EUR', 'el', 'Asia/Nicosia', '^CY\d{8}[A-Z]$', 'CY12345678L', '^\d{4}$'),
            self::euCountry('CZ', 'Csehország', 'Czechia', 'CZK', 'cs', 'Europe/Prague', '^CZ\d{8,10}$', 'CZ12345678', '^\d{3}\s?\d{2}$'),
            self::euCountry('DE', 'Németország', 'Germany', 'EUR', 'de', 'Europe/Berlin', '^DE\d{9}$', 'DE123456789', '^\d{5}$'),
            self::euCountry('DK', 'Dánia', 'Denmark', 'DKK', 'da', 'Europe/Copenhagen', '^DK\d{8}$', 'DK12345678', '^\d{4}$'),
            self::euCountry('EE', 'Észtország', 'Estonia', 'EUR', 'et', 'Europe/Tallinn', '^EE\d{9}$', 'EE123456789', '^\d{5}$'),
            self::euCountry('ES', 'Spanyolország', 'Spain', 'EUR', 'es', 'Europe/Madrid', '^ES[A-Z0-9]\d{7}[A-Z0-9]$', 'ESA12345674', '^\d{5}$'),
            self::euCountry('FI', 'Finnország', 'Finland', 'EUR', 'fi', 'Europe/Helsinki', '^FI\d{8}$', 'FI12345678', '^\d{5}$'),
            self::euCountry('FR', 'Franciaország', 'France', 'EUR', 'fr', 'Europe/Paris', '^FR[A-HJ-NP-Z0-9]{2}\d{9}$', 'FRXX123456789', '^\d{5}$'),
            self::euCountry('GR', 'Görögország', 'Greece', 'EUR', 'el', 'Europe/Athens', '^EL\d{9}$', 'EL123456789', '^\d{3}\s?\d{2}$', 'EL'),
            self::euCountry('HR', 'Horvátország', 'Croatia', 'EUR', 'hr', 'Europe/Zagreb', '^HR\d{11}$', 'HR12345678901', '^\d{5}$'),
            [
                'code' => 'HU',
                'name_hu' => 'Magyarország',
                'name_en' => 'Hungary',
                'default_currency' => 'HUF',
                'default_locale' => 'hu',
                'default_timezone' => 'Europe/Budapest',
                'capability_level' => CapabilityLevel::Full->value,
                'tax_id_format' => [
                    'domestic_pattern' => '^\d{8}-\d-\d{2}$',
                    'domestic_example' => '12345678-2-42',
                    'eu_vat_prefix' => 'HU',
                    'eu_vat_pattern' => '^HU\d{8}$',
                    'vies' => true,
                ],
                'address_format' => [
                    'fields' => ['postal_code', 'city', 'street_name', 'street_type', 'house_number'],
                    'postal_code_pattern' => '^\d{4}$',
                    'requires_state' => false,
                ],
            ],
            self::euCountry('IE', 'Írország', 'Ireland', 'EUR', 'en', 'Europe/Dublin', '^IE\d{7}[A-W]{1,2}$', 'IE1234567T', '^[A-Z0-9]{3}\s?[A-Z0-9]{4}$'),
            self::euCountry('IT', 'Olaszország', 'Italy', 'EUR', 'it', 'Europe/Rome', '^IT\d{11}$', 'IT12345678901', '^\d{5}$'),
            self::euCountry('LT', 'Litvánia', 'Lithuania', 'EUR', 'lt', 'Europe/Vilnius', '^LT(\d{9}|\d{12})$', 'LT123456789', '^\d{5}$'),
            self::euCountry('LU', 'Luxemburg', 'Luxembourg', 'EUR', 'fr', 'Europe/Luxembourg', '^LU\d{8}$', 'LU12345678', '^\d{4}$'),
            self::euCountry('LV', 'Lettország', 'Latvia', 'EUR', 'lv', 'Europe/Riga', '^LV\d{11}$', 'LV12345678901', '^\d{4}$'),
            self::euCountry('MT', 'Málta', 'Malta', 'EUR', 'en', 'Europe/Malta', '^MT\d{8}$', 'MT12345678', '^[A-Z]{3}\s?\d{4}$'),
            self::euCountry('NL', 'Hollandia', 'Netherlands', 'EUR', 'nl', 'Europe/Amsterdam', '^NL\d{9}B\d{2}$', 'NL123456789B01', '^\d{4}\s?[A-Z]{2}$'),
            self::euCountry('PL', 'Lengyelország', 'Poland', 'PLN', 'pl', 'Europe/Warsaw', '^PL\d{10}$', 'PL1234567890', '^\d{2}-\d{3}$'),
            self::euCountry('PT', 'Portugália', 'Portugal', 'EUR', 'pt', 'Europe/Lisbon', '^PT\d{9}$', 'PT123456789', '^\d{4}-\d{3}$'),
            self::euCountry('RO', 'Románia', 'Romania', 'RON', 'ro', 'Europe/Bucharest', '^RO\d{2,10}$', 'RO1234567890', '^\d{6}$'),
            self::euCountry('SE', 'Svédország', 'Sweden', 'SEK', 'sv', 'Europe/Stockholm', '^SE\d{12}$', 'SE123456789012', '^\d{3}\s?\d{2}$'),
            self::euCountry('SI', 'Szlovénia', 'Slovenia', 'EUR', 'sl', 'Europe/Ljubljana', '^SI\d{8}$', 'SI12345678', '^\d{4}$'),
            self::euCountry('SK', 'Szlovákia', 'Slovakia', 'EUR', 'sk', 'Europe/Bratislava', '^SK\d{10}$', 'SK1234567890', '^\d{3}\s?\d{2}$'),
            [
                'code' => 'GB',
                'name_hu' => 'Egyesült Királyság',
                'name_en' => 'United Kingdom',
                'default_currency' => 'GBP',
                'default_locale' => 'en',
                'default_timezone' => 'Europe/London',
                'capability_level' => CapabilityLevel::Commercial->value,
                'tax_id_format' => [
                    'vat_pattern' => '^GB(\d{9}|\d{12}|GD\d{3}|HA\d{3})$',
                    'vat_example' => 'GB123456789',
                    'vies' => false,
                ],
                'address_format' => [
                    'fields' => ['address_line_1', 'address_line_2', 'city', 'postcode'],
                    'postal_code_pattern' => '^[A-Z]{1,2}\d[A-Z\d]?\s?\d[A-Z]{2}$',
                    'requires_state' => false,
                ],
            ],
            [
                'code' => 'US',
                'name_hu' => 'Egyesült Államok',
                'name_en' => 'United States',
                'default_currency' => 'USD',
                'default_locale' => 'en',
                'default_timezone' => 'America/New_York',
                'capability_level' => CapabilityLevel::Commercial->value,
                'tax_id_format' => [
                    'ein_pattern' => '^\d{2}-\d{7}$',
                    'ein_example' => '12-3456789',
                    'vies' => false,
                ],
                'address_format' => [
                    'fields' => ['address_line_1', 'address_line_2', 'city', 'state', 'zip'],
                    'postal_code_pattern' => '^\d{5}(-\d{4})?$',
                    'requires_state' => true,
                    'date_format' => 'MM/DD/YYYY',
                    'paper_size' => 'Letter',
                ],
            ],
        ];
    }

    /**
     * @return array{
     *     code: string,
     *     name_hu: string,
     *     name_en: string,
     *     default_currency: string,
     *     default_locale: string,
     *     default_timezone: string,
     *     capability_level: string,
     *     tax_id_format: array<string, mixed>,
     *     address_format: array<string, mixed>
     * }
     */
    private static function euCountry(
        string $code,
        string $nameHu,
        string $nameEn,
        string $currency,
        string $locale,
        string $timezone,
        string $euVatPattern,
        string $euVatExample,
        string $postalPattern,
        ?string $euVatPrefix = null,
    ): array {
        return [
            'code' => $code,
            'name_hu' => $nameHu,
            'name_en' => $nameEn,
            'default_currency' => $currency,
            'default_locale' => $locale,
            'default_timezone' => $timezone,
            'capability_level' => CapabilityLevel::Commercial->value,
            'tax_id_format' => [
                'eu_vat_prefix' => $euVatPrefix ?? $code,
                'eu_vat_pattern' => $euVatPattern,
                'eu_vat_example' => $euVatExample,
                'vies' => true,
            ],
            'address_format' => [
                'fields' => ['postal_code', 'city', 'street_address'],
                'postal_code_pattern' => $postalPattern,
                'requires_state' => false,
            ],
        ];
    }

    /**
     * @return list<array{
     *     country_code: string,
     *     code: string,
     *     name_hu: string,
     *     name_en: string,
     *     rate_basis_points: int,
     *     valid_from: string,
     *     valid_to: ?string
     * }>
     */
    public static function vatRates(): array
    {
        return [
            self::rate('HU', 'standard', 'Általános ÁFA-kulcs (25%)', 'Standard VAT rate (25%)', 2500, '2009-07-01', '2011-12-31'),
            self::rate('HU', 'standard', 'Általános ÁFA-kulcs (27%)', 'Standard VAT rate (27%)', 2700, '2012-01-01'),
            self::rate('HU', 'reduced_1', 'Kedvezményes ÁFA-kulcs (18%)', 'Reduced VAT rate (18%)', 1800, '2009-07-01'),
            self::rate('HU', 'reduced_2', 'Kedvezményes ÁFA-kulcs (5%)', 'Reduced VAT rate (5%)', 500, '2004-05-01'),
            self::rate('HU', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '2004-05-01'),
            self::rate('HU', 'aam', 'Alanyi adómentes (AAM)', 'Subject-exempt (AAM)', 0, '2004-05-01'),
            self::rate('HU', 'tam', 'Tárgyi adómentes (TAM)', 'Activity-exempt (TAM)', 0, '2004-05-01'),

            self::rate('AT', 'standard', 'Általános ÁFA-kulcs (20%)', 'Standard VAT rate (20%)', 2000, '1984-01-01'),
            self::rate('AT', 'reduced_1', 'Kedvezményes ÁFA-kulcs (13%)', 'Reduced VAT rate (13%)', 1300, '2016-01-01'),
            self::rate('AT', 'reduced_2', 'Kedvezményes ÁFA-kulcs (10%)', 'Reduced VAT rate (10%)', 1000, '1984-01-01'),
            self::rate('AT', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '1995-01-01'),

            self::rate('DE', 'standard', 'Általános ÁFA-kulcs (19%)', 'Standard VAT rate (19%)', 1900, '2021-01-01'),
            self::rate('DE', 'reduced_1', 'Kedvezményes ÁFA-kulcs (7%)', 'Reduced VAT rate (7%)', 700, '2021-01-01'),
            self::rate('DE', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '2021-01-01'),

            self::rate('SK', 'standard', 'Általános ÁFA-kulcs (20%)', 'Standard VAT rate (20%)', 2000, '2011-01-01', '2024-12-31'),
            self::rate('SK', 'standard', 'Általános ÁFA-kulcs (23%)', 'Standard VAT rate (23%)', 2300, '2025-01-01'),
            self::rate('SK', 'reduced_1', 'Kedvezményes ÁFA-kulcs (19%)', 'Reduced VAT rate (19%)', 1900, '2025-01-01'),
            self::rate('SK', 'reduced_2', 'Kedvezményes ÁFA-kulcs (5%)', 'Reduced VAT rate (5%)', 500, '2025-01-01'),
            self::rate('SK', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '2004-05-01'),

            self::rate('CZ', 'standard', 'Általános ÁFA-kulcs (21%)', 'Standard VAT rate (21%)', 2100, '2013-01-01'),
            self::rate('CZ', 'reduced_1', 'Kedvezményes ÁFA-kulcs (12%)', 'Reduced VAT rate (12%)', 1200, '2024-01-01'),
            self::rate('CZ', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '2004-05-01'),

            self::rate('PL', 'standard', 'Általános ÁFA-kulcs (23%)', 'Standard VAT rate (23%)', 2300, '2011-01-01'),
            self::rate('PL', 'reduced_1', 'Kedvezményes ÁFA-kulcs (8%)', 'Reduced VAT rate (8%)', 800, '2011-01-01'),
            self::rate('PL', 'reduced_2', 'Kedvezményes ÁFA-kulcs (5%)', 'Reduced VAT rate (5%)', 500, '2011-01-01'),
            self::rate('PL', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '2004-05-01'),

            self::rate('RO', 'standard', 'Általános ÁFA-kulcs (19%)', 'Standard VAT rate (19%)', 1900, '2017-01-01'),
            self::rate('RO', 'reduced_1', 'Kedvezményes ÁFA-kulcs (9%)', 'Reduced VAT rate (9%)', 900, '2015-06-01'),
            self::rate('RO', 'reduced_2', 'Kedvezményes ÁFA-kulcs (5%)', 'Reduced VAT rate (5%)', 500, '2008-12-01'),
            self::rate('RO', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '2007-01-01'),

            self::rate('FR', 'standard', 'Általános ÁFA-kulcs (20%)', 'Standard VAT rate (20%)', 2000, '2014-01-01'),
            self::rate('FR', 'reduced_1', 'Kedvezményes ÁFA-kulcs (10%)', 'Reduced VAT rate (10%)', 1000, '2014-01-01'),
            self::rate('FR', 'reduced_2', 'Kedvezményes ÁFA-kulcs (5,5%)', 'Reduced VAT rate (5.5%)', 550, '2012-01-01'),
            self::rate('FR', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '2012-01-01'),

            self::rate('IT', 'standard', 'Általános ÁFA-kulcs (22%)', 'Standard VAT rate (22%)', 2200, '2013-10-01'),
            self::rate('IT', 'reduced_1', 'Kedvezményes ÁFA-kulcs (10%)', 'Reduced VAT rate (10%)', 1000, '1995-01-01'),
            self::rate('IT', 'reduced_2', 'Kedvezményes ÁFA-kulcs (5%)', 'Reduced VAT rate (5%)', 500, '2016-01-01'),
            self::rate('IT', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '1995-01-01'),

            self::rate('ES', 'standard', 'Általános ÁFA-kulcs (21%)', 'Standard VAT rate (21%)', 2100, '2012-09-01'),
            self::rate('ES', 'reduced_1', 'Kedvezményes ÁFA-kulcs (10%)', 'Reduced VAT rate (10%)', 1000, '2012-09-01'),
            self::rate('ES', 'reduced_2', 'Kedvezményes ÁFA-kulcs (4%)', 'Super-reduced VAT rate (4%)', 400, '1995-01-01'),
            self::rate('ES', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '1995-01-01'),

            self::rate('NL', 'standard', 'Általános ÁFA-kulcs (21%)', 'Standard VAT rate (21%)', 2100, '2012-10-01'),
            self::rate('NL', 'reduced_1', 'Kedvezményes ÁFA-kulcs (9%)', 'Reduced VAT rate (9%)', 900, '2019-01-01'),
            self::rate('NL', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '1995-01-01'),

            self::rate('GB', 'standard', 'Általános ÁFA-kulcs (20%)', 'Standard VAT rate (20%)', 2000, '2011-01-04'),
            self::rate('GB', 'reduced_1', 'Kedvezményes ÁFA-kulcs (5%)', 'Reduced VAT rate (5%)', 500, '1997-09-01'),
            self::rate('GB', 'zero', '0%-os ÁFA-kulcs', 'Zero VAT rate (0%)', 0, '1973-04-01'),

            self::rate('US', 'exempt', 'ÁFA-mentes (forgalmi adó külön)', 'VAT-exempt (sales tax handled separately)', 0, '1970-01-01'),
        ];
    }

    /**
     * @return array{
     *     country_code: string,
     *     code: string,
     *     name_hu: string,
     *     name_en: string,
     *     rate_basis_points: int,
     *     valid_from: string,
     *     valid_to: ?string
     * }
     */
    private static function rate(
        string $countryCode,
        string $code,
        string $nameHu,
        string $nameEn,
        int $basisPoints,
        string $validFrom,
        ?string $validTo = null,
    ): array {
        return [
            'country_code' => $countryCode,
            'code' => $code,
            'name_hu' => $nameHu,
            'name_en' => $nameEn,
            'rate_basis_points' => $basisPoints,
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
        ];
    }

    private static function treatment(string $countryCode, string $code): string
    {
        return match ([$countryCode, $code]) {
            ['US', 'exempt'] => 'not_applicable',
            ['HU', 'aam'] => 'subject_exempt',
            ['HU', 'tam'] => 'activity_exempt',
            ['HU', 'standard'], ['AT', 'standard'], ['DE', 'standard'], ['SK', 'standard'], ['CZ', 'standard'], ['PL', 'standard'], ['RO', 'standard'], ['FR', 'standard'], ['IT', 'standard'], ['ES', 'standard'], ['NL', 'standard'], ['GB', 'standard'] => 'standard',
            ['HU', 'reduced_1'], ['HU', 'reduced_2'], ['AT', 'reduced_1'], ['AT', 'reduced_2'], ['DE', 'reduced_1'], ['SK', 'reduced_1'], ['SK', 'reduced_2'], ['CZ', 'reduced_1'], ['PL', 'reduced_1'], ['PL', 'reduced_2'], ['RO', 'reduced_1'], ['RO', 'reduced_2'], ['FR', 'reduced_1'], ['FR', 'reduced_2'], ['IT', 'reduced_1'], ['IT', 'reduced_2'], ['ES', 'reduced_1'], ['ES', 'reduced_2'], ['NL', 'reduced_1'], ['GB', 'reduced_1'] => 'reduced',
            ['HU', 'zero'], ['AT', 'zero'], ['DE', 'zero'], ['SK', 'zero'], ['CZ', 'zero'], ['PL', 'zero'], ['RO', 'zero'], ['FR', 'zero'], ['IT', 'zero'], ['ES', 'zero'], ['NL', 'zero'], ['GB', 'zero'] => 'zero_rated',
            default => 'unclassified',
        };
    }
}

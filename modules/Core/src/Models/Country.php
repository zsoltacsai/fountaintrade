<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use FountainTrade\Core\Contracts\Countries\CapabilityLevel;
use FountainTrade\Core\Contracts\Countries\CountryData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $code
 * @property string $name_hu
 * @property string $name_en
 * @property string $default_currency
 * @property string $default_locale
 * @property string $default_timezone
 * @property CapabilityLevel $capability_level
 * @property array<string, mixed>|null $tax_id_format
 * @property array<string, mixed>|null $address_format
 */
final class Country extends Model
{
    protected $table = 'core_countries';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = [
        'code',
        'name_hu',
        'name_en',
        'default_currency',
        'default_locale',
        'default_timezone',
        'capability_level',
        'tax_id_format',
        'address_format',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capability_level' => CapabilityLevel::class,
            'tax_id_format' => 'array',
            'address_format' => 'array',
        ];
    }

    /**
     * @return HasMany<VatRate, $this>
     */
    public function vatRates(): HasMany
    {
        return $this->hasMany(VatRate::class, 'country_code', 'code');
    }

    public function toData(): CountryData
    {
        return new CountryData(
            code: $this->code,
            nameHu: $this->name_hu,
            nameEn: $this->name_en,
            defaultCurrency: $this->default_currency,
            defaultLocale: $this->default_locale,
            defaultTimezone: $this->default_timezone,
            capabilityLevel: $this->capability_level,
            taxIdFormat: is_array($this->tax_id_format) ? $this->tax_id_format : [],
            addressFormat: is_array($this->address_format) ? $this->address_format : [],
        );
    }
}

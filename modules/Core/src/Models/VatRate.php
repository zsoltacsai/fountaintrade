<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $country_code
 * @property string $code
 * @property string $name_hu
 * @property string $name_en
 * @property int $rate_basis_points
 * @property string $treatment
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_to
 */
final class VatRate extends Model
{
    protected $table = 'core_vat_rates';

    /** @var list<string> */
    protected $fillable = [
        'country_code',
        'code',
        'name_hu',
        'name_en',
        'rate_basis_points',
        'treatment',
        'valid_from',
        'valid_to',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_basis_points' => 'integer',
            'valid_from' => 'immutable_date',
            'valid_to' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Country, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }

    public function toData(): VatRateData
    {
        return new VatRateData(
            countryCode: $this->country_code,
            code: $this->code,
            nameHu: $this->name_hu,
            nameEn: $this->name_en,
            rateBasisPoints: $this->rate_basis_points,
            treatment: VatTreatment::tryFrom($this->treatment) ?? VatTreatment::Unclassified,
            validFrom: $this->valid_from,
            validTo: $this->valid_to,
        );
    }
}

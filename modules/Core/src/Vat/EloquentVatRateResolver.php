<?php

declare(strict_types=1);

namespace FountainTrade\Core\Vat;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateNotFound;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Models\VatRate;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentVatRateResolver implements VatRateResolver
{
    public function find(string $countryCode, string $rateCode, ?DateTimeInterface $date = null): ?VatRateData
    {
        $normalizedCountry = strtoupper(trim($countryCode));
        $normalizedCode = strtolower(trim($rateCode));

        if ($normalizedCountry === '' || $normalizedCode === '') {
            return null;
        }

        $targetDate = $this->normalizeDate($date)->toDateString();

        $rate = $this->activeOn($normalizedCountry, $targetDate)
            ->where('code', $normalizedCode)
            ->orderByDesc('valid_from')
            ->first();

        return $rate?->toData();
    }

    public function resolve(string $countryCode, string $rateCode, ?DateTimeInterface $date = null): VatRateData
    {
        $effectiveDate = $this->normalizeDate($date);

        return $this->find($countryCode, $rateCode, $effectiveDate)
            ?? throw VatRateNotFound::forCountryAndCode(strtoupper(trim($countryCode)), strtolower(trim($rateCode)), $effectiveDate);
    }

    public function forCountry(string $countryCode, ?DateTimeInterface $date = null): array
    {
        $normalizedCountry = strtoupper(trim($countryCode));

        if ($normalizedCountry === '') {
            return [];
        }

        $targetDate = $this->normalizeDate($date)->toDateString();

        $rates = $this->activeOn($normalizedCountry, $targetDate)
            ->orderByDesc('valid_from')
            ->get();

        /** @var array<string, VatRateData> $unique */
        $unique = [];

        foreach ($rates as $rate) {
            if (! isset($unique[$rate->code])) {
                $unique[$rate->code] = $rate->toData();
            }
        }

        $list = array_values($unique);

        usort($list, static fn (VatRateData $a, VatRateData $b): int => [$b->rateBasisPoints, $a->code] <=> [$a->rateBasisPoints, $b->code]);

        return $list;
    }

    /**
     * @return Builder<VatRate>
     */
    private function activeOn(string $countryCode, string $date): Builder
    {
        return VatRate::query()
            ->where('country_code', $countryCode)
            ->whereDate('valid_from', '<=', $date)
            ->where(static function (Builder $query) use ($date): void {
                $query->whereNull('valid_to')
                    ->orWhereDate('valid_to', '>=', $date);
            });
    }

    private function normalizeDate(?DateTimeInterface $date): CarbonImmutable
    {
        $configured = config('app.timezone');
        $timezone = is_string($configured) && $configured !== '' ? $configured : 'UTC';

        if ($date === null) {
            return CarbonImmutable::today($timezone);
        }

        return CarbonImmutable::instance($date)->setTimezone($timezone);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Contracts\SaleDirectory;

final class PreviewLookups
{
    /** @var array<string, VatRateData|null> */
    private array $rates = [];

    /** @var array<string, array{nav_category_name: string, valid_from: string, valid_to: ?string}|null> */
    private array $mappings = [];

    /** @var array<string, SaleData|null> */
    private array $sales = [];

    public function rate(VatRateResolver $vatRates, string $rateCode, CarbonImmutable $date): ?VatRateData
    {
        $key = $rateCode.'|'.$date->toDateString();

        if (! array_key_exists($key, $this->rates)) {
            $this->rates[$key] = $vatRates->find('HU', $rateCode, $date);
        }

        return $this->rates[$key];
    }

    /**
     * @return array{nav_category_name: string, valid_from: string, valid_to: ?string}|null
     */
    public function mapping(NavVatCategoryMappings $mappings, int $tenantId, VatRateData $rate, CarbonImmutable $date): ?array
    {
        $key = $tenantId.'|'.$rate->code.'|'.$rate->rateBasisPoints.'|'.$date->toDateString();

        if (! array_key_exists($key, $this->mappings)) {
            $this->mappings[$key] = $mappings->findForRate($tenantId, $rate, $date);
        }

        return $this->mappings[$key];
    }

    public function sale(SaleDirectory $sales, int|string $id): ?SaleData
    {
        $key = (string) $id;

        if (! array_key_exists($key, $this->sales)) {
            $this->sales[$key] = $sales->find($id);
        }

        return $this->sales[$key];
    }
}

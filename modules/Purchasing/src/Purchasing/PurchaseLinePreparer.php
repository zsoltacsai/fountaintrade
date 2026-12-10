<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Vat\VatBreakdown;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;

final readonly class PurchaseLinePreparer
{
    public const int MAX_MINOR_AMOUNT = 2147483647;

    public function __construct(
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private ProductCatalog $products,
        private VatCalculator $vat,
    ) {}

    public function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        if ($tenant === null) {
            throw InvalidPurchase::unknownTenant();
        }

        return $tenant->summary->currencyCode;
    }

    /**
     * @param  list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>  $lines
     * @return list<array{product_id: int, description: string, quantity: string, unit_cost_net: Money, vat_rate_bp: int, net: Money, vat: Money, gross: Money}>
     */
    public function prepare(array $lines, string $currency): array
    {
        if ($lines === []) {
            throw InvalidPurchase::emptyLines();
        }

        $prepared = [];

        foreach ($lines as $line) {
            $sku = trim($line['product_sku']);
            $quantity = str_replace(',', '.', trim($line['quantity']));

            if ($sku === '' || preg_match('/^(?:0|[1-9]\d{0,8})(?:\.\d{1,3})?$/', $quantity) !== 1 || (float) $quantity <= 0) {
                throw InvalidPurchase::invalidLine();
            }

            $product = $this->products->findBySku($sku);

            if ($product === null) {
                throw InvalidPurchase::unknownProduct($sku);
            }

            if (! $product->active) {
                throw InvalidPurchase::inactiveProduct($sku);
            }

            $unitCost = str_replace(',', '.', trim($line['unit_cost']));

            if (preg_match('/^\d{1,9}(?:\.\d{1,2})?$/', $unitCost) !== 1) {
                throw InvalidPurchase::invalidLine();
            }

            $unitNet = Money::ofMajor($unitCost, $currency, RoundingRule::HalfUp);
            $this->assertFits($unitNet);
            $breakdown = $this->price($unitNet, $quantity, $line['vat_rate_bp']);

            $prepared[] = [
                'product_id' => $product->id,
                'description' => mb_substr($product->name, 0, 255),
                'quantity' => $quantity,
                'unit_cost_net' => $unitNet,
                'vat_rate_bp' => $line['vat_rate_bp'],
                'net' => $breakdown->net,
                'vat' => $breakdown->vat,
                'gross' => $breakdown->gross,
            ];
        }

        return $prepared;
    }

    public function price(Money $unitNet, string $quantity, int $vatRateBp): VatBreakdown
    {
        $net = $unitNet->multipliedBy($quantity, RoundingRule::HalfUp);
        $this->assertFits($net);
        $breakdown = $this->vat->fromNet($net, $vatRateBp);
        $this->assertFits($breakdown->vat);
        $this->assertFits($breakdown->gross);

        return $breakdown;
    }

    /**
     * @param  list<array{net: Money, vat: Money, gross: Money}>  $prepared
     * @return array{net: Money, vat: Money, gross: Money}
     */
    public function totals(array $prepared, string $currency): array
    {
        $net = Money::zero($currency);
        $vat = Money::zero($currency);
        $gross = Money::zero($currency);

        foreach ($prepared as $line) {
            $net = $net->plus($line['net']);
            $vat = $vat->plus($line['vat']);
            $gross = $gross->plus($line['gross']);
        }

        $this->assertFits($net);
        $this->assertFits($vat);
        $this->assertFits($gross);

        return ['net' => $net, 'vat' => $vat, 'gross' => $gross];
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, ProductData>
     */
    public function products(array $productIds): array
    {
        return $this->products->findMany($productIds);
    }

    private function assertFits(Money $amount): void
    {
        if ($amount->minorAmount() > self::MAX_MINOR_AMOUNT) {
            throw InvalidPurchase::amountTooLarge();
        }
    }
}

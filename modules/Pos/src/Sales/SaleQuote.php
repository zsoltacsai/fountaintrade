<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Core\Contracts\Vat\VatRateNotFound;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Pos\Contracts\InvalidSale;
use FountainTrade\Pos\Contracts\PaymentMethod;

final readonly class SaleQuote
{
    public function __construct(
        private TillGate $gate,
        private ProductCatalog $products,
        private LinePricing $pricing,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private VatCalculator $vat,
        private VatRateResolver $vatRates,
        private SaleVatDate $vatDates,
    ) {}

    /**
     * @param  list<array{product_sku?: string|null, quantity: string, unit_price: string, vat_rate_code: string, price_basis?: string|null}>  $lines
     * @return array<string, mixed>
     *
     * @throws InvalidSale
     * @throws VatRateNotFound
     */
    public function calculate(array $lines, PaymentMethod $paymentMethod, ?string $cashReceived, string $locale): array
    {
        $this->gate->authorize();

        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        if ($tenant === null) {
            throw InvalidSale::unknownTenant();
        }

        $currency = $tenant->summary->currencyCode;
        $date = $this->vatDates->at($tenantId);
        $net = Money::zero($currency);
        $vat = Money::zero($currency);
        $gross = Money::zero($currency);
        $quotedLines = [];
        /** @var array<string, array{vat_rate_code: string, rate_basis_points: int, net: Money, vat: Money, gross: Money}> $breakdown */
        $breakdown = [];

        foreach ($lines as $line) {
            $quantity = str_replace(',', '.', trim($line['quantity']));

            if (preg_match('/^(?:0|[1-9]\d{0,8})(?:\.\d{1,3})?$/', $quantity) !== 1 || (float) $quantity <= 0) {
                throw InvalidSale::invalidLine();
            }

            $priced = $this->pricing->resolve($this->product($line['product_sku'] ?? null), $line, $currency);
            AmountLimit::assertProductFits($currency, $priced->unitPrice, $quantity);
            $unitPrice = Money::ofMajor($priced->unitPrice, $currency, RoundingRule::HalfUp);
            $rate = $this->vatRates->resolve($tenant->summary->countryCode, $priced->vatRateCode, $date);

            if ($priced->priceBasis === 'gross') {
                $split = $this->vat->fromGross($unitPrice->multipliedBy($quantity, RoundingRule::HalfUp), $rate->rateBasisPoints, $rate->code);
            } else {
                $split = $this->vat->fromNet($unitPrice->multipliedBy($quantity, RoundingRule::HalfUp), $rate->rateBasisPoints, $rate->code);
            }

            AmountLimit::assertMoneyFits($split->net, $split->vat, $split->gross);
            $net = $net->plus($split->net);
            $vat = $vat->plus($split->vat);
            $gross = $gross->plus($split->gross);

            $quotedLines[] = [
                'unit_price' => $priced->unitPrice,
                'price_basis' => $priced->priceBasis,
                'vat_rate_code' => $priced->vatRateCode,
                'price_mismatch' => $priced->priceMismatch,
                'net_total' => $split->net->minorAmount(),
                'vat_total' => $split->vat->minorAmount(),
                'gross_total' => $split->gross->minorAmount(),
                'gross_total_formatted' => $split->gross->format($locale),
            ];

            $row = $breakdown[$rate->code] ?? [
                'vat_rate_code' => $rate->code,
                'rate_basis_points' => $rate->rateBasisPoints,
                'net' => Money::zero($currency),
                'vat' => Money::zero($currency),
                'gross' => Money::zero($currency),
            ];
            $breakdown[$rate->code] = [
                ...$row,
                'net' => $row['net']->plus($split->net),
                'vat' => $row['vat']->plus($split->vat),
                'gross' => $row['gross']->plus($split->gross),
            ];
        }

        AmountLimit::assertMoneyFits($net, $vat, $gross);

        if ($paymentMethod === PaymentMethod::Cash && $cashReceived !== null && $cashReceived !== '') {
            AmountLimit::assertMajorFits($currency, $cashReceived);
        }

        $rounding = CashRounding::difference($gross->minorAmount(), $currency, $paymentMethod);
        $payable = Money::ofMinor($gross->minorAmount() + $rounding, $currency);
        $paid = $paymentMethod === PaymentMethod::Card
            ? $gross
            : Money::ofMajor($cashReceived === null || $cashReceived === '' ? '0' : str_replace(',', '.', $cashReceived), $currency, RoundingRule::HalfUp);
        $cashShort = $paymentMethod === PaymentMethod::Cash && $paid->lessThan($payable);
        $change = $cashShort ? Money::zero($currency) : $paid->minus($payable);

        return [
            'currency' => $currency,
            'lines' => $quotedLines,
            'vat_breakdown' => array_values(array_map(static fn (array $row): array => [
                'vat_rate_code' => $row['vat_rate_code'],
                'rate_basis_points' => $row['rate_basis_points'],
                'net_total' => $row['net']->minorAmount(),
                'vat_total' => $row['vat']->minorAmount(),
                'gross_total' => $row['gross']->minorAmount(),
                'net_total_formatted' => $row['net']->format($locale),
                'vat_total_formatted' => $row['vat']->format($locale),
                'gross_total_formatted' => $row['gross']->format($locale),
            ], $breakdown)),
            'net_total' => $net->minorAmount(),
            'vat_total' => $vat->minorAmount(),
            'gross_total' => $gross->minorAmount(),
            'rounding_total' => $rounding,
            'payable_total' => $payable->minorAmount(),
            'paid_total' => $paid->minorAmount(),
            'change_total' => $change->minorAmount(),
            'cash_short' => $cashShort,
            'net_total_formatted' => $net->format($locale),
            'vat_total_formatted' => $vat->format($locale),
            'gross_total_formatted' => $gross->format($locale),
            'rounding_total_formatted' => Money::ofMinor($rounding, $currency)->format($locale),
            'payable_total_formatted' => $payable->format($locale),
            'paid_total_formatted' => $paid->format($locale),
            'change_total_formatted' => $change->format($locale),
        ];
    }

    /**
     * @throws InvalidSale
     */
    private function product(?string $sku): ?ProductData
    {
        $sku = trim((string) $sku);

        if ($sku === '') {
            return null;
        }

        $product = $this->products->findBySku($sku);

        if ($product === null) {
            throw InvalidSale::unknownProduct($sku);
        }

        if (! $product->active) {
            throw InvalidSale::inactiveProduct($sku);
        }

        return $product;
    }
}

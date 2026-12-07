<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Pos\Contracts\InvalidSale;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Events\SaleCompleted;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleLine;
use FountainTrade\Pos\Receipts\ReceiptNumberSequence;
use Illuminate\Support\Facades\DB;

final readonly class Checkout
{
    public function __construct(
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private ProductCatalog $products,
        private LocationDirectory $locations,
        private CustomerDirectory $customers,
        private StockLedger $ledger,
        private VatCalculator $vat,
        private VatRateResolver $vatRates,
        private ReceiptNumberSequence $receiptNumbers,
    ) {}

    /**
     * @param  list<array{product_sku?: string|null, description?: string|null, quantity: string, unit_price: string, vat_rate_code: string, price_basis?: string|null}>  $lines
     */
    public function complete(
        int $locationId,
        ?int $customerId,
        PaymentMethod $paymentMethod,
        ?string $cashReceived,
        ?string $note,
        ?int $actorId,
        array $lines,
    ): SaleData {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        if ($tenant === null) {
            throw InvalidSale::unknownTenant();
        }

        $currency = $tenant->summary->currencyCode;
        $location = $this->locations->find($locationId);

        if ($location === null) {
            throw InvalidSale::unknownLocation();
        }

        if (! $location->active) {
            throw InvalidSale::inactiveLocation();
        }

        if ($customerId !== null && $this->customers->find($customerId) === null) {
            throw InvalidSale::unknownCustomer();
        }

        $prepared = $this->prepareLines($lines, $currency, $tenant->summary->countryCode);
        $netTotal = Money::zero($currency);
        $vatTotal = Money::zero($currency);
        $grossTotal = Money::zero($currency);

        foreach ($prepared as $line) {
            $netTotal = $netTotal->plus($line['net']);
            $vatTotal = $vatTotal->plus($line['vat']);
            $grossTotal = $grossTotal->plus($line['gross']);
        }

        $roundingMinor = CashRounding::difference($grossTotal->minorAmount(), $currency, $paymentMethod);
        $payable = Money::ofMinor($grossTotal->minorAmount() + $roundingMinor, $currency);

        $paid = $paymentMethod === PaymentMethod::Card
            ? $grossTotal
            : Money::ofMajor($cashReceived ?? '0', $currency, RoundingRule::HalfUp);

        if ($paymentMethod === PaymentMethod::Cash && $paid->lessThan($payable)) {
            throw InvalidSale::cashShort();
        }

        $change = $paid->minus($payable);

        $connection = DB::connection();
        $sale = $connection->transaction(function () use (
            $connection,
            $locationId,
            $customerId,
            $paymentMethod,
            $note,
            $actorId,
            $prepared,
            $currency,
            $netTotal,
            $vatTotal,
            $grossTotal,
            $paid,
            $change,
            $roundingMinor,
        ): Sale {
            $sale = Sale::query()->create([
                'location_id' => $locationId,
                'customer_id' => $customerId,
                'currency_code' => $currency,
                'payment_method' => $paymentMethod,
                'net_total' => $netTotal->minorAmount(),
                'vat_total' => $vatTotal->minorAmount(),
                'gross_total' => $grossTotal->minorAmount(),
                'paid_total' => $paid->minorAmount(),
                'change_total' => $change->minorAmount(),
                'rounding_total' => $roundingMinor,
                'note' => $note,
                'receipt_number' => $this->receiptNumbers->next(),
                'receipt_token' => bin2hex(random_bytes(32)),
                'actor_id' => $actorId,
                'completed_at' => now(),
            ]);

            foreach ($prepared as $line) {
                SaleLine::query()->create([
                    'sale_id' => $sale->id,
                    'product_id' => $line['product_id'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price_net' => $line['unit_price_net']->minorAmount(),
                    'vat_rate_basis_points' => $line['vat_rate_bp'],
                    'vat_rate_code' => $line['vat_rate_code'],
                    'vat_treatment' => $line['vat_treatment']->value,
                    'net_total' => $line['net']->minorAmount(),
                    'vat_total' => $line['vat']->minorAmount(),
                    'gross_total' => $line['gross']->minorAmount(),
                    'is_manual' => $line['is_manual'],
                ]);
            }

            foreach ($prepared as $line) {
                if ($line['product_id'] === null) {
                    continue;
                }

                $this->ledger->record(new StockMovementInput(
                    locationId: $locationId,
                    productId: $line['product_id'],
                    quantity: '-'.$line['quantity'],
                    reason: StockMovementReason::Issue,
                    note: 'POS sale #'.$sale->id,
                    actorId: $actorId,
                ));
            }

            $manualLines = array_values(array_filter($prepared, static fn (array $line): bool => $line['is_manual']));
            $manualGross = array_sum(array_map(static fn (array $line): int => $line['gross']->minorAmount(), $manualLines));

            $connection->afterCommit(static fn () => event(new SaleCompleted(
                tenantId: $sale->tenant_id,
                saleId: $sale->id,
                locationId: $sale->location_id,
                customerId: $sale->customer_id,
                currencyCode: $sale->currency_code,
                paymentMethod: $sale->payment_method,
                netTotal: $sale->net_total,
                vatTotal: $sale->vat_total,
                grossTotal: $sale->gross_total,
                roundingTotal: $sale->rounding_total,
                manualLineCount: count($manualLines),
                manualGrossTotal: $manualGross,
                actorId: $sale->actor_id,
                occurredAt: $sale->completed_at->toImmutable(),
            )));

            return $sale;
        });

        return $sale->load('lines')->toData();
    }

    /**
     * @param  list<array{product_sku?: string|null, description?: string|null, quantity: string, unit_price: string, vat_rate_code: string, price_basis?: string|null}>  $lines
     * @return list<array{product_id: int|null, is_manual: bool, description: string, quantity: string, unit_price_net: Money, vat_rate_bp: int, vat_rate_code: string, vat_treatment: VatTreatment, net: Money, vat: Money, gross: Money}>
     */
    private function prepareLines(array $lines, string $currency, string $countryCode): array
    {
        if ($lines === []) {
            throw InvalidSale::emptyLines();
        }

        $prepared = [];

        foreach ($lines as $line) {
            $quantity = str_replace(',', '.', trim($line['quantity']));

            if (preg_match('/^(?:0|[1-9]\d{0,8})(?:\.\d{1,3})?$/', $quantity) !== 1 || (float) $quantity <= 0) {
                throw InvalidSale::invalidLine();
            }

            $product = $this->product($line['product_sku'] ?? null);
            $description = trim((string) ($line['description'] ?? ''));

            if ($description === '' && $product !== null) {
                $description = $product->name;
            }

            if ($description === '') {
                throw InvalidSale::invalidLine();
            }

            $priceBasis = ($line['price_basis'] ?? 'net') === 'gross' ? 'gross' : 'net';
            $unitPrice = Money::ofMajor($line['unit_price'], $currency, RoundingRule::HalfUp);
            $vatRate = $this->vatRates->resolve($countryCode, $line['vat_rate_code'], $this->vatDate($countryCode));

            if ($priceBasis === 'gross') {
                $breakdown = $this->vat->fromGross($unitPrice->multipliedBy($quantity, RoundingRule::HalfUp), $vatRate->rateBasisPoints, $vatRate->code);
                $unitNet = $breakdown->net->dividedBy($quantity, RoundingRule::HalfUp);
            } else {
                $unitNet = $unitPrice;
                $breakdown = $this->vat->fromNet($unitNet->multipliedBy($quantity, RoundingRule::HalfUp), $vatRate->rateBasisPoints, $vatRate->code);
            }

            $prepared[] = [
                'product_id' => $product?->id,
                'is_manual' => $product === null,
                'description' => mb_substr($description, 0, 255),
                'quantity' => $quantity,
                'unit_price_net' => $unitNet,
                'vat_rate_bp' => $vatRate->rateBasisPoints,
                'vat_rate_code' => $vatRate->code,
                'vat_treatment' => $vatRate->treatment,
                'net' => $breakdown->net,
                'vat' => $breakdown->vat,
                'gross' => $breakdown->gross,
            ];
        }

        return $prepared;
    }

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

    private function vatDate(string $countryCode): CarbonImmutable
    {
        if ($countryCode !== 'HU') {
            return CarbonImmutable::instance(now());
        }

        return CarbonImmutable::parse(now('Europe/Budapest')->toDateString(), (string) config('app.timezone'));
    }
}

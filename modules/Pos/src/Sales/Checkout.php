<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use Brick\Math\BigDecimal;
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
use FountainTrade\Pos\Closings\ClosedDayGuard;
use FountainTrade\Pos\Closings\ClosingLock;
use FountainTrade\Pos\Contracts\InvalidSale;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Events\SaleCompleted;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleLine;
use FountainTrade\Pos\Offline\OfflineFlag;
use FountainTrade\Pos\Offline\OfflineSaleInput;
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
        private SaleVatDate $vatDates,
        private LinePricing $pricing,
        private ClosedDayGuard $closedDays,
        private CashDrawerGate $drawers,
        private ClosingLock $closing,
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
        ?OfflineSaleInput $offline = null,
        bool $catalogPricing = false,
        bool $allowManualPrices = true,
    ): SaleData {
        $connection = DB::connection();

        if ($connection->transactionLevel() > 0) {
            $this->closing->shared();
        }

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

        if ($offline === null && $paymentMethod === PaymentMethod::Cash && $this->drawers->hasRegister($locationId) && ! $this->drawers->isOpen($locationId)) {
            throw InvalidSale::cashSessionRequired();
        }

        $soldAt = $offline->completedAt ?? CarbonImmutable::now();

        if ($this->closedDays->isClosed($locationId, $soldAt)) {
            throw InvalidSale::dayClosed();
        }

        $prepared = $this->prepareLines($lines, $currency, $tenant->summary->countryCode, $tenantId, $offline, $catalogPricing && $offline === null, $allowManualPrices);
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

        if ($paymentMethod === PaymentMethod::Cash) {
            AmountLimit::assertMajorFits($currency, $cashReceived ?? '0');
        }

        $paid = $paymentMethod === PaymentMethod::Card
            ? $grossTotal
            : Money::ofMajor(str_replace(',', '.', trim($cashReceived ?? '0')), $currency, RoundingRule::HalfUp);

        if ($paymentMethod === PaymentMethod::Cash && $paid->lessThan($payable)) {
            throw InvalidSale::cashShort();
        }

        $change = $paid->minus($payable);
        AmountLimit::assertMoneyFits($netTotal, $vatTotal, $grossTotal, $payable, $paid, $change);

        $sale = $connection->transaction(function () use (
            $connection,
            $soldAt,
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
            $offline,
        ): Sale {
            $this->closing->shared();

            if ($this->closedDays->isClosedUnderLock($locationId, $soldAt)) {
                throw InvalidSale::dayClosed();
            }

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
                'receipt_number' => $offline->receiptNumber ?? $this->receiptNumbers->next(),
                'receipt_token' => $offline->receiptToken ?? bin2hex(random_bytes(32)),
                'actor_id' => $actorId,
                'completed_at' => $offline->completedAt ?? now(),
                'client_uuid' => $offline?->clientUuid,
                'device_id' => $offline?->deviceId,
                'device_sequence' => $offline?->deviceSequence,
                'device_completed_at' => $offline?->deviceCompletedAt,
            ]);

            $flags = array_map(static fn (OfflineFlag $flag): string => $flag->value, $offline->flags ?? []);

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
                    'unknown_sku' => $line['unknown_sku'],
                ]);

                if ($line['unknown_sku'] !== null) {
                    $flags[] = OfflineFlag::ProductUnknown->value;
                }
            }

            foreach ($prepared as $line) {
                if ($line['product_id'] === null) {
                    continue;
                }

                if ($offline !== null && $this->wouldGoNegative($locationId, $line['product_id'], $line['quantity'])) {
                    $flags[] = OfflineFlag::NegativeStock->value;
                }

                $this->ledger->record(new StockMovementInput(
                    locationId: $locationId,
                    productId: $line['product_id'],
                    quantity: '-'.$line['quantity'],
                    reason: StockMovementReason::Issue,
                    note: 'POS sale #'.$sale->id,
                    actorId: $actorId,
                    allowNegative: $offline !== null,
                ));
            }

            if ($offline !== null) {
                $sale->update(['offline_flags' => array_values(array_unique($flags))]);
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
     * @return list<array{product_id: int|null, unknown_sku: string|null, is_manual: bool, description: string, quantity: string, unit_price_net: Money, vat_rate_bp: int, vat_rate_code: string, vat_treatment: VatTreatment, net: Money, vat: Money, gross: Money}>
     */
    private function prepareLines(array $lines, string $currency, string $countryCode, int $tenantId, ?OfflineSaleInput $offline, bool $catalogPricing, bool $allowManualPrices): array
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

            $sku = trim((string) ($line['product_sku'] ?? ''));
            $product = $this->product($sku, $offline !== null);
            $unknownSku = $product === null && $sku !== '' ? mb_substr($sku, 0, 64) : null;
            $description = trim((string) ($line['description'] ?? ''));

            if ($description === '' && $product !== null) {
                $description = $product->name;
            }

            if ($description === '' && $unknownSku !== null) {
                $description = $unknownSku;
            }

            if ($description === '') {
                throw InvalidSale::invalidLine();
            }

            $priceBasis = ($line['price_basis'] ?? 'net') === 'gross' ? 'gross' : 'net';
            $unitPriceInput = $line['unit_price'];
            $vatRateCode = $line['vat_rate_code'];
            $manualPrice = $product === null;

            if ($catalogPricing && $product !== null) {
                $priced = $this->pricing->resolve($product, $line, $currency);

                if ($priced->priceMismatch) {
                    throw InvalidSale::priceMismatch();
                }

                if ($priced->manualPrice && ! $allowManualPrices) {
                    throw InvalidSale::manualPriceForbidden();
                }

                $priceBasis = $priced->priceBasis;
                $unitPriceInput = $priced->unitPrice;
                $vatRateCode = $priced->vatRateCode;
                $manualPrice = $priced->manualPrice;
            }

            AmountLimit::assertProductFits($currency, $unitPriceInput, $quantity);
            $unitPrice = Money::ofMajor(str_replace(',', '.', trim($unitPriceInput)), $currency, RoundingRule::HalfUp);
            $vatRate = $this->vatRates->resolve($countryCode, $vatRateCode, $this->vatDates->at($tenantId, $offline?->vatAt));

            if ($priceBasis === 'gross') {
                $breakdown = $this->vat->fromGross($unitPrice->multipliedBy($quantity, RoundingRule::HalfUp), $vatRate->rateBasisPoints, $vatRate->code);
                $unitNet = $breakdown->net->dividedBy($quantity, RoundingRule::HalfUp);
            } else {
                $unitNet = $unitPrice;
                $breakdown = $this->vat->fromNet($unitNet->multipliedBy($quantity, RoundingRule::HalfUp), $vatRate->rateBasisPoints, $vatRate->code);
            }

            AmountLimit::assertMoneyFits($unitNet, $breakdown->net, $breakdown->vat, $breakdown->gross);

            $prepared[] = [
                'product_id' => $product?->id,
                'unknown_sku' => $unknownSku,
                'is_manual' => $manualPrice,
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

    private function product(string $sku, bool $lenient): ?ProductData
    {
        if ($sku === '') {
            return null;
        }

        $product = $this->products->findBySku($sku);

        if ($product === null) {
            return $lenient ? null : throw InvalidSale::unknownProduct($sku);
        }

        if (! $product->active) {
            return $lenient ? null : throw InvalidSale::inactiveProduct($sku);
        }

        return $product;
    }

    private function wouldGoNegative(int $locationId, int $productId, string $quantity): bool
    {
        $available = BigDecimal::of($this->ledger->level($locationId, $productId)->quantity ?? '0');

        return $available->isLessThan(BigDecimal::of($quantity));
    }
}

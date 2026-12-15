<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Returns;

use Brick\Math\BigRational;
use Carbon\CarbonImmutable;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Money\RoundingRule;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Pos\Closings\ClosedDayGuard;
use FountainTrade\Pos\Closings\ClosingLock;
use FountainTrade\Pos\Contracts\InvalidSaleReturn;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\ReturnType;
use FountainTrade\Pos\Contracts\SaleReturnData;
use FountainTrade\Pos\Events\SaleReturned;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleLine;
use FountainTrade\Pos\Models\SaleReturn;
use FountainTrade\Pos\Models\SaleReturnLine;
use FountainTrade\Pos\Offline\OfflineFlag;
use FountainTrade\Pos\Offline\OfflineReturnInput;
use FountainTrade\Pos\Receipts\ReceiptNumberSequence;
use FountainTrade\Pos\Sales\CashRounding;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class ProcessReturn
{
    public function __construct(
        private StockLedger $ledger,
        private CashBook $cash,
        private VatCalculator $vat,
        private ReceiptNumberSequence $receiptNumbers,
        private ClosedDayGuard $closedDays,
        private ClosingLock $closing,
    ) {}

    /**
     * @param  list<array{sale_line_id: int, quantity: string}>  $lines
     */
    public function partial(
        int $saleId,
        array $lines,
        ?PaymentMethod $refundMethod,
        ?string $reason,
        ?int $actorId,
        ?OfflineReturnInput $offline = null,
    ): SaleReturnData {
        if ($lines === []) {
            throw InvalidSaleReturn::emptyLines();
        }

        return $this->execute(
            saleId: $saleId,
            type: ReturnType::Partial,
            requestedLines: $lines,
            refundMethod: $refundMethod,
            reason: $reason,
            actorId: $actorId,
            offline: $offline,
        );
    }

    public function storno(
        int $saleId,
        ?PaymentMethod $refundMethod,
        ?string $reason,
        ?int $actorId,
        ?OfflineReturnInput $offline = null,
    ): SaleReturnData {
        return $this->execute(
            saleId: $saleId,
            type: ReturnType::Storno,
            requestedLines: null,
            refundMethod: $refundMethod,
            reason: $reason,
            actorId: $actorId,
            offline: $offline,
        );
    }

    /**
     * @param  list<array{sale_line_id: int, quantity: string}>|null  $requestedLines
     */
    private function execute(
        int $saleId,
        ReturnType $type,
        ?array $requestedLines,
        ?PaymentMethod $refundMethod,
        ?string $reason,
        ?int $actorId,
        ?OfflineReturnInput $offline,
    ): SaleReturnData {
        $connection = DB::connection();

        $return = $connection->transaction(function () use (
            $connection,
            $saleId,
            $type,
            $requestedLines,
            $refundMethod,
            $reason,
            $actorId,
            $offline,
        ): SaleReturn {
            $this->closing->shared();

            $sale = Sale::query()->whereKey($saleId)->lockForUpdate()->first();

            if (! $sale instanceof Sale) {
                throw InvalidSaleReturn::unknownSale();
            }

            if ($this->closedDays->isClosedUnderLock($sale->location_id, $offline->returnedAt ?? CarbonImmutable::now())) {
                throw InvalidSaleReturn::dayClosed();
            }

            $saleLines = SaleLine::query()
                ->where('sale_id', $sale->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $priorByLine = $this->priorReturnsByLine(array_values(array_map('intval', $saleLines->keys()->all())));
            $currency = $sale->currency_code;

            $items = $requestedLines === null
                ? $this->remainingItemsForStorno($saleLines->all(), $priorByLine)
                : $this->requestedItems($requestedLines, $saleLines->all(), $priorByLine);

            $preparedLines = [];
            $netTotal = Money::zero($currency);
            $vatTotal = Money::zero($currency);
            $grossTotal = Money::zero($currency);

            foreach ($items as $item) {
                /** @var SaleLine $saleLine */
                $saleLine = $item['sale_line'];
                $qtyMillis = $item['quantity_millis'];
                $origMillis = $item['orig_millis'];
                $prior = $priorByLine[$saleLine->id] ?? ['qty' => 0, 'net' => 0, 'vat' => 0, 'gross' => 0];
                $remainingMillis = $origMillis - $prior['qty'];
                $remainingNet = $saleLine->net_total - $prior['net'];
                $remainingVat = $saleLine->vat_total - $prior['vat'];
                $remainingGross = $saleLine->gross_total - $prior['gross'];

                if ($qtyMillis === $remainingMillis) {
                    $net = Money::ofMinor($remainingNet, $currency);
                    $vat = Money::ofMinor($remainingVat, $currency);
                    $gross = Money::ofMinor($remainingGross, $currency);
                } else {
                    $proportionalNet = BigRational::of($saleLine->net_total)
                        ->multipliedBy($qtyMillis)
                        ->dividedBy($origMillis)
                        ->toScale(0, RoundingRule::HalfUp->toBrickRoundingMode())
                        ->toInt();
                    $boundedNet = max(0, min($remainingNet, $proportionalNet));
                    $breakdown = $this->vat->fromNet(
                        Money::ofMinor($boundedNet, $currency),
                        $saleLine->vat_rate_basis_points,
                    );

                    if ($breakdown->vat->minorAmount() > $remainingVat || $breakdown->gross->minorAmount() > $remainingGross) {
                        $vat = Money::ofMinor(min($breakdown->vat->minorAmount(), $remainingVat), $currency);
                        $net = Money::ofMinor(min($boundedNet, max(0, $remainingGross - $vat->minorAmount())), $currency);
                        $gross = $net->plus($vat);
                    } else {
                        $net = $breakdown->net;
                        $vat = $breakdown->vat;
                        $gross = $breakdown->gross;
                    }
                }

                $netTotal = $netTotal->plus($net);
                $vatTotal = $vatTotal->plus($vat);
                $grossTotal = $grossTotal->plus($gross);

                $preparedLines[] = [
                    'sale_line_id' => $saleLine->id,
                    'product_id' => $saleLine->product_id,
                    'is_manual' => $saleLine->is_manual,
                    'description' => $saleLine->description,
                    'quantity' => QuantityMillis::fromMillis($qtyMillis),
                    'unit_price_net' => $saleLine->unit_price_net,
                    'vat_rate_bp' => $saleLine->vat_rate_basis_points,
                    'vat_rate_code' => $saleLine->vat_rate_code,
                    'vat_treatment' => $saleLine->vat_treatment,
                    'net' => $net,
                    'vat' => $vat,
                    'gross' => $gross,
                ];
            }

            $resolvedMethod = $refundMethod ?? $sale->payment_method;
            $roundingMinor = CashRounding::difference($grossTotal->minorAmount(), $currency, $resolvedMethod);

            $saleReturn = SaleReturn::query()->create([
                'sale_id' => $sale->id,
                'location_id' => $sale->location_id,
                'type' => $type,
                'receipt_number' => $offline->receiptNumber ?? $this->receiptNumbers->next(),
                'refund_method' => $resolvedMethod,
                'currency_code' => $currency,
                'net_total' => $netTotal->minorAmount(),
                'vat_total' => $vatTotal->minorAmount(),
                'gross_total' => $grossTotal->minorAmount(),
                'rounding_total' => $roundingMinor,
                'reason' => $reason,
                'actor_id' => $actorId,
                'returned_at' => $offline->returnedAt ?? now(),
                'client_uuid' => $offline?->clientUuid,
                'device_id' => $offline?->deviceId,
                'device_sequence' => $offline?->deviceSequence,
                'device_completed_at' => $offline?->deviceCompletedAt,
                'offline_flags' => $offline === null ? null : array_map(static fn (OfflineFlag $flag): string => $flag->value, $offline->flags),
            ]);

            foreach ($preparedLines as $line) {
                SaleReturnLine::query()->create([
                    'return_id' => $saleReturn->id,
                    'sale_line_id' => $line['sale_line_id'],
                    'product_id' => $line['product_id'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price_net' => $line['unit_price_net'],
                    'vat_rate_basis_points' => $line['vat_rate_bp'],
                    'vat_rate_code' => $line['vat_rate_code'],
                    'vat_treatment' => $line['vat_treatment']?->value,
                    'net_total' => $line['net']->minorAmount(),
                    'vat_total' => $line['vat']->minorAmount(),
                    'gross_total' => $line['gross']->minorAmount(),
                    'is_manual' => $line['is_manual'],
                ]);
            }

            foreach ($preparedLines as $line) {
                if ($line['product_id'] === null) {
                    continue;
                }

                $this->ledger->record(new StockMovementInput(
                    locationId: $sale->location_id,
                    productId: $line['product_id'],
                    quantity: $line['quantity'],
                    reason: StockMovementReason::Receipt,
                    note: 'POS return #'.$saleReturn->id,
                    actorId: $actorId,
                ));
            }

            $refundPayable = Money::ofMinor($grossTotal->minorAmount() + $roundingMinor, $currency);

            if ($resolvedMethod === PaymentMethod::Cash && $refundPayable->isPositive()) {
                $recorded = null;

                try {
                    $recorded = $this->cash->recordRefund(
                        locationId: $sale->location_id,
                        amount: $refundPayable->majorAmount(),
                        reference: 'return:#'.$saleReturn->id,
                        actorId: $actorId,
                    );
                } catch (CashOperationRejected $rejected) {
                    if ($offline === null) {
                        throw $rejected;
                    }
                }

                if ($recorded === null && $offline !== null) {
                    $saleReturn->update(['offline_flags' => [...($saleReturn->offline_flags ?? []), OfflineFlag::CashNotRecorded->value]]);
                }
            }

            $connection->afterCommit(static fn () => event(new SaleReturned(
                tenantId: $saleReturn->tenant_id,
                returnId: $saleReturn->id,
                saleId: $saleReturn->sale_id,
                locationId: $saleReturn->location_id,
                type: $saleReturn->type,
                refundMethod: $saleReturn->refund_method,
                currencyCode: $saleReturn->currency_code,
                netTotal: $saleReturn->net_total,
                vatTotal: $saleReturn->vat_total,
                grossTotal: $saleReturn->gross_total,
                roundingTotal: $saleReturn->rounding_total,
                actorId: $saleReturn->actor_id,
                occurredAt: $saleReturn->returned_at->toImmutable(),
            )));

            return $saleReturn;
        });

        return $return->load('lines')->toData();
    }

    /**
     * @param  list<int>  $saleLineIds
     * @return array<int, array{qty: int, net: int, vat: int, gross: int}>
     */
    private function priorReturnsByLine(array $saleLineIds): array
    {
        if ($saleLineIds === []) {
            return [];
        }

        $totals = [];

        foreach (SaleReturnLine::query()->whereIn('sale_line_id', $saleLineIds)->get() as $line) {
            $totals[$line->sale_line_id] ??= ['qty' => 0, 'net' => 0, 'vat' => 0, 'gross' => 0];
            $totals[$line->sale_line_id]['qty'] += QuantityMillis::toMillis($line->quantity);
            $totals[$line->sale_line_id]['net'] += $line->net_total;
            $totals[$line->sale_line_id]['vat'] += $line->vat_total;
            $totals[$line->sale_line_id]['gross'] += $line->gross_total;
        }

        return $totals;
    }

    /**
     * @param  array<int, SaleLine>  $saleLines
     * @param  array<int, array{qty: int, net: int, vat: int, gross: int}>  $priorByLine
     * @return list<array{sale_line: SaleLine, quantity_millis: int, orig_millis: int}>
     */
    private function remainingItemsForStorno(array $saleLines, array $priorByLine): array
    {
        $items = [];

        foreach ($saleLines as $saleLine) {
            $origMillis = QuantityMillis::toMillis($saleLine->quantity);
            $returnedMillis = $priorByLine[$saleLine->id]['qty'] ?? 0;
            $remainingMillis = $origMillis - $returnedMillis;

            if ($remainingMillis <= 0) {
                continue;
            }

            $items[] = [
                'sale_line' => $saleLine,
                'quantity_millis' => $remainingMillis,
                'orig_millis' => $origMillis,
            ];
        }

        if ($items === []) {
            throw InvalidSaleReturn::alreadyFullyReturned();
        }

        return $items;
    }

    /**
     * @param  list<array{sale_line_id: int, quantity: string}>  $requestedLines
     * @param  array<int, SaleLine>  $saleLines
     * @param  array<int, array{qty: int, net: int, vat: int, gross: int}>  $priorByLine
     * @return list<array{sale_line: SaleLine, quantity_millis: int, orig_millis: int}>
     */
    private function requestedItems(array $requestedLines, array $saleLines, array $priorByLine): array
    {
        $seen = [];
        $items = [];

        foreach ($requestedLines as $requested) {
            $lineId = (int) $requested['sale_line_id'];

            if (isset($seen[$lineId])) {
                throw InvalidSaleReturn::duplicateSaleLine();
            }

            $seen[$lineId] = true;
            $saleLine = $saleLines[$lineId] ?? null;

            if (! $saleLine instanceof SaleLine) {
                throw InvalidSaleReturn::unknownSaleLine();
            }

            try {
                $qtyMillis = QuantityMillis::toMillis((string) $requested['quantity']);
            } catch (InvalidArgumentException) {
                throw InvalidSaleReturn::invalidQuantity();
            }

            if ($qtyMillis <= 0) {
                throw InvalidSaleReturn::invalidQuantity();
            }

            $origMillis = QuantityMillis::toMillis($saleLine->quantity);
            $returnedMillis = $priorByLine[$lineId]['qty'] ?? 0;
            $remainingMillis = $origMillis - $returnedMillis;

            if ($remainingMillis <= 0 || $qtyMillis > $remainingMillis) {
                throw InvalidSaleReturn::quantityExceedsRemaining();
            }

            $items[] = [
                'sale_line' => $saleLine,
                'quantity_millis' => $qtyMillis,
                'orig_millis' => $origMillis,
            ];
        }

        return $items;
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final readonly class ReceivePurchase
{
    public function __construct(
        private PurchaseLinePreparer $preparer,
        private SupplierDirectory $suppliers,
        private LocationDirectory $locations,
        private ReceiptStore $store,
        private DeliveryNoteGuard $deliveryNotes,
    ) {}

    /**
     * @param  list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>  $lines
     */
    public function complete(
        int $locationId,
        ?int $supplierId,
        ?string $note,
        ?int $actorId,
        array $lines,
        ?string $idempotencyKey = null,
        ?string $deliveryNoteNumber = null,
        ?string $deliveryNoteOverrideReason = null,
    ): ReceiptOutcome {
        $fingerprint = $this->store->fingerprint([
            'location_id' => $locationId,
            'supplier_id' => $supplierId,
            'note' => $note,
            'delivery_note_number' => $deliveryNoteNumber,
            'delivery_note_override_reason' => $deliveryNoteOverrideReason,
            'lines' => $this->canonicalLines($lines),
        ]);

        $replayed = $this->store->replay($idempotencyKey, $fingerprint);

        if ($replayed !== null) {
            return $replayed;
        }

        $currency = $this->preparer->currencyCode();
        $supplier = $supplierId === null ? null : $this->suppliers->find($supplierId);

        if ($supplierId !== null && $supplier === null) {
            throw InvalidPurchase::unknownSupplier();
        }

        if ($supplier !== null && ! $supplier->active) {
            throw InvalidPurchase::inactiveSupplier();
        }

        $location = $this->locations->find($locationId);

        if ($location === null) {
            throw InvalidPurchase::unknownLocation();
        }

        if (! $location->active) {
            throw InvalidPurchase::inactiveLocation();
        }

        $prepared = $this->preparer->prepare($lines, $currency);
        $totals = $this->preparer->totals($prepared, $currency);
        $connection = DB::connection();

        try {
            return $connection->transaction(function () use ($connection, $supplier, $locationId, $currency, $totals, $note, $deliveryNoteNumber, $deliveryNoteOverrideReason, $idempotencyKey, $fingerprint, $actorId, $prepared): ReceiptOutcome {
                $this->deliveryNotes->lock($supplier?->id, $deliveryNoteNumber);
                $replayed = $this->store->replay($idempotencyKey, $fingerprint);

                if ($replayed !== null) {
                    return $replayed;
                }

                $override = $this->deliveryNotes->overrideReason($supplier?->id, $deliveryNoteNumber, $deliveryNoteOverrideReason);

                $receipt = $this->store->persist($connection, [
                    'supplier_id' => $supplier?->id,
                    'supplier_name' => $supplier?->name,
                    'order_id' => null,
                    'location_id' => $locationId,
                    'currency' => $currency,
                    'totals' => $totals,
                    'note' => $note,
                    'delivery_note_number' => $deliveryNoteNumber,
                    'delivery_note_override_reason' => $override,
                    'idempotency_key' => $idempotencyKey,
                    'idempotency_hash' => $idempotencyKey === null ? null : $fingerprint,
                    'actor_id' => $actorId,
                ], $prepared);

                return new ReceiptOutcome($receipt->load('lines')->toData(), false);
            }, TransactionAttempts::CONCURRENT_WRITE);
        } catch (UniqueConstraintViolationException $exception) {
            return $this->store->replay($idempotencyKey, $fingerprint) ?? throw $exception;
        }
    }

    /**
     * @param  list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>  $lines
     * @return list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>
     */
    private function canonicalLines(array $lines): array
    {
        $canonical = array_map(static function (array $line): array {
            $quantity = str_replace(',', '.', trim($line['quantity']));
            $unitCost = str_replace(',', '.', trim($line['unit_cost']));

            if (preg_match('/^(?:0|[1-9]\d{0,8})(?:\.\d{1,3})?$/', $quantity) === 1) {
                $quantity = Quantity::format(Quantity::thousandths($quantity));
            }

            if (preg_match('/^\d{1,9}(?:\.\d{1,2})?$/', $unitCost) === 1) {
                [$whole, $fraction] = array_pad(explode('.', $unitCost, 2), 2, '');
                $unitCost = $whole.'.'.str_pad($fraction, 2, '0');
            }

            return [
                'product_sku' => trim($line['product_sku']),
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'vat_rate_bp' => (int) $line['vat_rate_bp'],
            ];
        }, $lines);

        usort($canonical, static fn (array $a, array $b): int => [$a['product_sku'], $a['quantity'], $a['unit_cost'], $a['vat_rate_bp']]
            <=> [$b['product_sku'], $b['quantity'], $b['unit_cost'], $b['vat_rate_bp']]);

        return $canonical;
    }
}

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
    ): ReceiptOutcome {
        $fingerprint = $this->store->fingerprint([
            'location_id' => $locationId,
            'supplier_id' => $supplierId,
            'note' => $note,
            'delivery_note_number' => $deliveryNoteNumber,
            'lines' => $lines,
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
            $receipt = $connection->transaction(fn () => $this->store->persist($connection, [
                'supplier_id' => $supplier?->id,
                'supplier_name' => $supplier?->name,
                'order_id' => null,
                'location_id' => $locationId,
                'currency' => $currency,
                'totals' => $totals,
                'note' => $note,
                'delivery_note_number' => $deliveryNoteNumber,
                'idempotency_key' => $idempotencyKey,
                'idempotency_hash' => $idempotencyKey === null ? null : $fingerprint,
                'actor_id' => $actorId,
            ], $prepared));
        } catch (UniqueConstraintViolationException $exception) {
            return $this->store->replay($idempotencyKey, $fingerprint) ?? throw $exception;
        }

        return new ReceiptOutcome($receipt->load('lines')->toData(), false);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InvalidStockTransfer;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockTransferData;
use FountainTrade\Inventory\Contracts\StockTransferInput;
use FountainTrade\Inventory\Contracts\StockTransferLineData;
use FountainTrade\Inventory\Contracts\StockTransfers;
use FountainTrade\Inventory\Events\StockTransferred;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Models\StockTransfer;
use FountainTrade\Inventory\Models\StockTransferLine;
use Illuminate\Support\Facades\DB;

final readonly class EloquentStockTransfers implements StockTransfers
{
    public function __construct(private StockLedger $ledger) {}

    public function transfer(StockTransferInput $input): StockTransferData
    {
        if ($input->fromLocationId === $input->toLocationId) {
            throw InvalidStockTransfer::sameLocation();
        }

        if ($input->lines === []) {
            throw InvalidStockTransfer::noLines();
        }

        $lines = [];

        foreach ($input->lines as $line) {
            if (isset($lines[$line->productId])) {
                throw InvalidStockTransfer::duplicateProduct($line->productId);
            }

            if (Quantity::toMillis($line->quantity) <= 0) {
                throw InvalidStockTransfer::nonPositiveQuantity($line->quantity);
            }

            $lines[$line->productId] = $line;
        }

        ksort($lines);

        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $input, $lines): StockTransferData {
            $locations = Location::query()
                ->whereIn('id', [$input->fromLocationId, $input->toLocationId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ([$input->fromLocationId, $input->toLocationId] as $locationId) {
                $location = $locations->get($locationId);

                if ($location === null) {
                    Location::query()->findOrFail($locationId);
                }

                if ($location !== null && ! $location->active) {
                    throw InactiveLocation::forMovement($location->id);
                }
            }

            $transfer = StockTransfer::query()->create([
                'from_location_id' => $input->fromLocationId,
                'to_location_id' => $input->toLocationId,
                'note' => $input->note,
                'actor_id' => $input->actorId,
            ]);

            $note = mb_substr(trim('Transfer #'.$transfer->id.($input->note === null ? '' : ': '.$input->note)), 0, 500);
            $stored = [];

            foreach ($lines as $line) {
                $out = $this->ledger->record(new StockMovementInput(
                    locationId: $input->fromLocationId,
                    productId: $line->productId,
                    quantity: '-'.ltrim($line->quantity, '+'),
                    reason: StockMovementReason::TransferOut,
                    note: $note,
                    actorId: $input->actorId,
                ));
                $in = $this->ledger->record(new StockMovementInput(
                    locationId: $input->toLocationId,
                    productId: $line->productId,
                    quantity: ltrim($line->quantity, '+'),
                    reason: StockMovementReason::TransferIn,
                    note: $note,
                    actorId: $input->actorId,
                    lots: array_map(
                        static fn (StockLotQuantity $lot): StockLotQuantity => new StockLotQuantity($lot->lotNumber, $lot->expiresOn, ltrim($lot->quantity, '-')),
                        $out->lots,
                    ),
                ));

                $stored[] = StockTransferLine::query()->create([
                    'transfer_id' => $transfer->id,
                    'product_id' => $line->productId,
                    'quantity' => Quantity::fromMillis(Quantity::toMillis($line->quantity)),
                    'out_movement_id' => $out->id,
                    'in_movement_id' => $in->id,
                ]);
            }

            $event = new StockTransferred(
                tenantId: $transfer->tenant_id,
                transferId: $transfer->id,
                fromLocationId: $transfer->from_location_id,
                toLocationId: $transfer->to_location_id,
                lineCount: count($stored),
                actorId: $input->actorId,
                occurredAt: now()->toImmutable(),
            );

            $connection->afterCommit(static fn () => event($event));

            return $this->data($transfer, $stored);
        });
    }

    public function find(int|string $id): ?StockTransferData
    {
        $transfer = StockTransfer::query()->with('lines')->find($id);

        return $transfer === null ? null : $this->data($transfer, $transfer->lines->values()->all());
    }

    public function recent(int $limit = 20): array
    {
        return array_values(StockTransfer::query()
            ->with('lines')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(fn (StockTransfer $transfer): StockTransferData => $this->data($transfer, $transfer->lines->values()->all()))
            ->all());
    }

    /**
     * @param  array<int, StockTransferLine>  $lines
     */
    private function data(StockTransfer $transfer, array $lines): StockTransferData
    {
        return new StockTransferData(
            id: $transfer->id,
            tenantId: $transfer->tenant_id,
            fromLocationId: $transfer->from_location_id,
            toLocationId: $transfer->to_location_id,
            note: $transfer->note,
            actorId: $transfer->actor_id,
            occurredAt: ($transfer->created_at ?? now())->toImmutable(),
            lines: array_map(static fn (StockTransferLine $line): StockTransferLineData => new StockTransferLineData(
                productId: $line->product_id,
                quantity: $line->quantity,
                outMovementId: $line->out_movement_id,
                inMovementId: $line->in_movement_id,
            ), array_values($lines)),
        );
    }
}

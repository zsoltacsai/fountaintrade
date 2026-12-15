<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use DateTimeImmutable;
use FountainTrade\Inventory\Contracts\InsufficientLotStock;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockLot;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\StockLotQuantity;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Inventory\Models\StockLot;
use FountainTrade\Inventory\Models\StockMovement;
use FountainTrade\Inventory\Models\StockMovementLot;
use Illuminate\Support\Collection;

final readonly class StockLotAllocator
{
    /**
     * @param  list<StockLotQuantity>  $lots
     * @return list<StockLotQuantity>
     */
    public function apply(StockMovement $movement, int $levelBefore, int $delta, StockMovementReason $reason, array $lots, bool $allowNegative = false): array
    {
        return $delta > 0
            ? $this->receive($movement, $levelBefore, $delta, $lots)
            : $this->issue($movement, $levelBefore, -$delta, $reason, $lots, $allowNegative);
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     * @return list<StockLotQuantity>
     */
    private function receive(StockMovement $movement, int $levelBefore, int $delta, array $lots): array
    {
        $total = 0;
        $allocations = [];
        $room = $lots === [] ? 0 : max(0, $levelBefore + $delta - $this->lotSum($movement));

        foreach ($lots as $input) {
            $quantity = self::lotMillis($input->quantity);

            if ($quantity <= 0) {
                throw InvalidStockLot::quantityMismatch();
            }

            $total += $quantity;
            $number = self::lotNumber($input->lotNumber);
            $expiresOn = self::expiry($input->expiresOn);
            $tracked = min($quantity, $room);
            $room -= $tracked;

            if ($tracked === 0) {
                continue;
            }

            $lot = $this->find($movement, $number);

            if ($lot === null) {
                $lot = StockLot::query()->create([
                    'location_id' => $movement->location_id,
                    'product_id' => $movement->product_id,
                    'lot_number' => $number,
                    'expires_on' => $expiresOn,
                    'quantity' => Quantity::fromMillis(0),
                ]);
            } elseif ($expiresOn !== null) {
                $current = $lot->expires_on?->format('Y-m-d');

                if ($current !== null && $current !== $expiresOn) {
                    throw InvalidStockLot::expiryMismatch($lot->lot_number);
                }

                $lot->setAttribute('expires_on', $expiresOn);
            }

            $after = Quantity::toMillis($lot->quantity) + $tracked;

            if ($after > Quantity::maxMillis()) {
                throw StockQuantityOverflow::forLevel($movement->location_id, $movement->product_id, $lot->quantity, Quantity::fromMillis($tracked));
            }

            $lot->quantity = Quantity::fromMillis($after);
            $lot->save();
            $allocations[] = $this->record($movement, $lot, $tracked);
        }

        if ($total > $delta) {
            throw InvalidStockLot::quantityMismatch();
        }

        return $allocations;
    }

    /**
     * @param  list<StockLotQuantity>  $lots
     * @return list<StockLotQuantity>
     */
    private function issue(StockMovement $movement, int $levelBefore, int $need, StockMovementReason $reason, array $lots, bool $allowNegative): array
    {
        $enforceExpiry = in_array($reason, [StockMovementReason::Issue, StockMovementReason::TransferOut, StockMovementReason::ProductionConsumption, StockMovementReason::ChannelSale], true);
        $today = new DateTimeImmutable('today');
        $lotsBefore = StockLot::query()
            ->where('location_id', $movement->location_id)
            ->where('product_id', $movement->product_id)
            ->lockForUpdate()
            ->get();
        $lotSum = $this->sum($lotsBefore);
        $blocked = $enforceExpiry ? $this->sum($lotsBefore->filter(static fn (StockLot $lot): bool => self::isExpired($lot, $today))) : 0;
        $perLot = [];
        $taken = 0;

        foreach ($lots as $input) {
            $quantity = self::lotMillis($input->quantity);

            if ($quantity <= 0) {
                throw InvalidStockLot::quantityMismatch();
            }

            $lot = $this->find($movement, self::lotNumber($input->lotNumber));

            if ($lot === null) {
                throw InsufficientLotStock::forLot($input->lotNumber, Quantity::fromMillis(0), Quantity::fromMillis($quantity));
            }

            if (Quantity::toMillis($lot->quantity) < $quantity) {
                throw InsufficientLotStock::forLot($input->lotNumber, $lot->quantity, Quantity::fromMillis($quantity));
            }

            if ($enforceExpiry && self::isExpired($lot, $today)) {
                throw InvalidStockLot::expired($lot->lot_number);
            }

            $taken += $quantity;
            $lot->quantity = Quantity::fromMillis(Quantity::toMillis($lot->quantity) - $quantity);
            $lot->save();
            $perLot[$lot->id] = [$lot, ($perLot[$lot->id][1] ?? 0) + $quantity];
        }

        if ($taken > $need) {
            throw InvalidStockLot::quantityMismatch();
        }

        $remaining = $need - $taken;

        if ($remaining > 0) {
            foreach ($this->fefoOrder($movement) as $lot) {
                if ($remaining === 0) {
                    break;
                }

                if ($enforceExpiry && self::isExpired($lot, $today)) {
                    continue;
                }

                $take = min($remaining, Quantity::toMillis($lot->quantity));
                $remaining -= $take;
                $lot->quantity = Quantity::fromMillis(Quantity::toMillis($lot->quantity) - $take);
                $lot->save();
                $perLot[$lot->id] = [$lot, ($perLot[$lot->id][1] ?? 0) + $take];
            }
        }

        if (! $allowNegative && $remaining > max(0, $levelBefore - $lotSum)) {
            throw InsufficientStock::forLevel(
                $movement->location_id,
                $movement->product_id,
                Quantity::fromMillis(max(0, $levelBefore - $blocked)),
                Quantity::fromMillis($need),
            );
        }

        return array_values(array_map(
            fn (array $entry): StockLotQuantity => $this->record($movement, $entry[0], -$entry[1]),
            $perLot,
        ));
    }

    /**
     * @return Collection<int, StockLot>
     */
    private function lotSum(StockMovement $movement): int
    {
        return $this->sum(StockLot::query()
            ->where('location_id', $movement->location_id)
            ->where('product_id', $movement->product_id)
            ->lockForUpdate()
            ->get());
    }

    private function fefoOrder(StockMovement $movement): Collection
    {
        return StockLot::query()
            ->where('location_id', $movement->location_id)
            ->where('product_id', $movement->product_id)
            ->where('quantity', '>', 0)
            ->orderByRaw('expires_on is null')
            ->orderBy('expires_on')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function find(StockMovement $movement, string $number): ?StockLot
    {
        return StockLot::query()
            ->where('location_id', $movement->location_id)
            ->where('product_id', $movement->product_id)
            ->where('lot_number', $number)
            ->lockForUpdate()
            ->first();
    }

    private function record(StockMovement $movement, StockLot $lot, int $signedMillis): StockLotQuantity
    {
        StockMovementLot::query()->create([
            'movement_id' => $movement->id,
            'lot_id' => $lot->id,
            'quantity' => Quantity::fromMillis($signedMillis),
        ]);

        return new StockLotQuantity($lot->lot_number, $lot->expires_on?->format('Y-m-d'), Quantity::fromMillis($signedMillis));
    }

    /**
     * @param  Collection<int, StockLot>  $lots
     */
    private function sum(Collection $lots): int
    {
        return (int) $lots->sum(static fn (StockLot $lot): int => Quantity::toMillis($lot->quantity));
    }

    private static function isExpired(StockLot $lot, DateTimeImmutable $today): bool
    {
        return $lot->expires_on !== null && $lot->expires_on->format('Y-m-d') < $today->format('Y-m-d');
    }

    private static function lotMillis(string $quantity): int
    {
        try {
            return Quantity::toMillis($quantity);
        } catch (InvalidStockMovement) {
            throw InvalidStockLot::quantityMismatch();
        }
    }

    private static function lotNumber(string $value): string
    {
        $number = trim($value);

        if ($number === '' || mb_strlen($number) > 64 || preg_match('/[\x00-\x1F\x7F]/', $number) === 1) {
            throw InvalidStockLot::badLotNumber();
        }

        return $number;
    }

    private static function expiry(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));

        if ($date === false || $date->format('Y-m-d') !== trim($value)) {
            throw InvalidStockLot::badExpiry($value);
        }

        return $date->format('Y-m-d');
    }
}

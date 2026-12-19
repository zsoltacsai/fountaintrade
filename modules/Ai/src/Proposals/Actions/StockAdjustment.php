<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Proposals\Actions;

use App\Models\User;
use FountainTrade\Ai\Models\ActionProposal;
use FountainTrade\Ai\Proposals\InvalidProposal;
use FountainTrade\Ai\Proposals\ProposalAction;
use FountainTrade\Ai\Proposals\ProposalCannotRun;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockLevelData;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;

final readonly class StockAdjustment implements ProposalAction
{
    public const string SOURCE_TYPE = 'ai_proposal';

    private const string QUANTITY_PATTERN = '/^-?\d{1,9}(?:\.\d{1,3})?$/';

    public function __construct(
        private StockLedger $ledger,
        private LocationDirectory $locations,
        private ProductCatalog $products,
    ) {}

    public static function type(): string
    {
        return 'stock_adjustment';
    }

    public function permission(): string
    {
        return 'inventory.stock.manage';
    }

    public function module(): string
    {
        return 'inventory';
    }

    /**
     * @return array{location_id: int, product_id: int, quantity: string}
     */
    public function normalise(array $payload): array
    {
        $locationId = $payload['location_id'] ?? null;
        $productId = $payload['product_id'] ?? null;
        $change = $this->change($payload['quantity'] ?? null);
        $invalid = [];

        $location = is_int($locationId) ? $this->locations->find($locationId) : null;

        if ($location === null || ! $location->active) {
            $invalid[] = 'location_id';
        }

        $product = is_int($productId) ? $this->products->find($productId) : null;

        if ($product === null || ! $product->active || $product->archived) {
            $invalid[] = 'product_id';
        }

        if ($change === null) {
            $invalid[] = 'quantity';
        }

        if ($invalid === [] && is_int($locationId) && is_int($productId) && $change !== null && bccomp(bcadd($this->currentQuantity($locationId, $productId), $change, 3), '0', 3) < 0) {
            $invalid[] = 'quantity';
        }

        if ($invalid !== [] || ! is_int($locationId) || ! is_int($productId) || $change === null) {
            throw new InvalidProposal($invalid === [] ? ['quantity'] : $invalid);
        }

        return ['location_id' => $locationId, 'product_id' => $productId, 'quantity' => $change];
    }

    public function preview(array $payload): array
    {
        $locationId = is_int($payload['location_id'] ?? null) ? $payload['location_id'] : 0;
        $productId = is_int($payload['product_id'] ?? null) ? $payload['product_id'] : 0;
        $delta = $this->change($payload['quantity'] ?? null) ?? '0.000';
        $current = bcadd($this->currentQuantity($locationId, $productId), '0', 3);

        return [
            'product_name' => $this->products->find($productId)?->name,
            'product_sku' => $this->products->find($productId)?->sku,
            'location_name' => $this->locations->find($locationId)?->name,
            'current_quantity' => $current,
            'change' => $delta,
            'resulting_quantity' => bcadd($current, $delta, 3),
        ];
    }

    public function execute(ActionProposal $proposal, array $payload, User $approver): int
    {
        try {
            $current = $this->normalise($payload);
        } catch (InvalidProposal) {
            throw new ProposalCannotRun('state_changed');
        }

        $locationId = $current['location_id'];
        $productId = $current['product_id'];
        $quantity = $current['quantity'];

        try {
            return (int) $this->ledger->record(new StockMovementInput(
                locationId: $locationId,
                productId: $productId,
                quantity: $quantity,
                reason: StockMovementReason::Adjustment,
                actorId: $approver->id,
                sourceType: self::SOURCE_TYPE,
                sourceId: $proposal->id,
            ))->id;
        } catch (InsufficientStock|StockQuantityOverflow) {
            throw new ProposalCannotRun('stock_insufficient');
        } catch (InactiveLocation) {
            throw new ProposalCannotRun('location_inactive');
        } catch (ProductNotInCatalog) {
            throw new ProposalCannotRun('product_missing');
        } catch (InvalidStockMovement) {
            throw new ProposalCannotRun('movement_invalid');
        }
    }

    /**
     * @return numeric-string|null
     */
    private function change(mixed $quantity): ?string
    {
        if (! is_string($quantity) || ! is_numeric($quantity) || preg_match(self::QUANTITY_PATTERN, $quantity) !== 1) {
            return null;
        }

        $normalised = bcadd($quantity, '0', 3);

        return bccomp($normalised, '0', 3) === 0 ? null : $normalised;
    }

    /**
     * @return numeric-string
     */
    private function currentQuantity(int $locationId, int $productId): string
    {
        $level = $this->ledger->level($locationId, $productId);
        $quantity = $level instanceof StockLevelData ? $level->quantity : '0.000';

        return is_numeric($quantity) ? $quantity : '0.000';
    }
}

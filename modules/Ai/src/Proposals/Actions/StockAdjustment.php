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
        $quantity = $payload['quantity'] ?? null;
        $invalid = [];

        $location = is_int($locationId) ? $this->locations->find($locationId) : null;

        if ($location === null || ! $location->active) {
            $invalid[] = 'location_id';
        }

        $product = is_int($productId) ? $this->products->find($productId) : null;

        if ($product === null || ! $product->active || $product->archived) {
            $invalid[] = 'product_id';
        }

        if (! is_string($quantity) || preg_match(self::QUANTITY_PATTERN, $quantity) !== 1 || bccomp($quantity, '0', 3) === 0) {
            $invalid[] = 'quantity';
        }

        if ($invalid === [] && is_int($locationId) && is_int($productId) && is_string($quantity)) {
            $quantity = bcadd($quantity, '0', 3);
            $current = $this->ledger->level($locationId, $productId)?->quantity ?? '0.000';

            if (bccomp(bcadd($current, $quantity, 3), '0', 3) < 0) {
                $invalid[] = 'quantity';
            }
        }

        if ($invalid !== [] || ! is_int($locationId) || ! is_int($productId) || ! is_string($quantity)) {
            throw new InvalidProposal($invalid === [] ? ['quantity'] : $invalid);
        }

        return ['location_id' => $locationId, 'product_id' => $productId, 'quantity' => $quantity];
    }

    public function preview(array $payload): array
    {
        $locationId = is_int($payload['location_id'] ?? null) ? $payload['location_id'] : 0;
        $productId = is_int($payload['product_id'] ?? null) ? $payload['product_id'] : 0;
        $delta = is_string($payload['quantity'] ?? null) ? $payload['quantity'] : '0.000';
        $location = $this->locations->find($locationId);
        $product = $this->products->find($productId);
        $current = $this->ledger->level($locationId, $productId)?->quantity ?? '0.000';

        return [
            'product_name' => $product?->name,
            'product_sku' => $product?->sku,
            'location_name' => $location?->name,
            'current_quantity' => bcadd($current, '0', 3),
            'change' => bcadd($delta, '0', 3),
            'resulting_quantity' => bcadd(bcadd($current, $delta, 3), '0', 3),
        ];
    }

    public function execute(ActionProposal $proposal, array $payload, User $approver): ?int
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
}

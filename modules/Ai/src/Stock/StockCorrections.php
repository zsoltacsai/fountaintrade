<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Stock;

use App\Models\User;
use FountainTrade\Ai\Models\ActionProposal;
use FountainTrade\Ai\Proposals\Actions\StockAdjustment;
use FountainTrade\Ai\Proposals\InvalidProposal;
use FountainTrade\Ai\Proposals\ProposalRefused;
use FountainTrade\Ai\Proposals\ProposalService;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Inventory\Contracts\StockLedger;

final readonly class StockCorrections
{
    public function __construct(
        private ProposalService $proposals,
        private StockLedger $ledger,
        private ManagesTenantContext $tenants,
    ) {}

    /**
     * @throws InvalidProposal
     * @throws ProposalRefused
     */
    public function proposeToZero(int $tenantId, User $user, int $locationId, int $productId): ActionProposal
    {
        return $this->tenants->runAs($tenantId, fn (): ActionProposal => $this->proposals->proposeAs(
            $tenantId,
            $user,
            StockAdjustment::type(),
            function () use ($locationId, $productId): array {
                $level = $this->ledger->level($locationId, $productId);

                if ($level === null || Decimal::compare($level->quantity, '0') >= 0) {
                    throw new ProposalRefused('state_changed');
                }

                return [
                    'location_id' => $locationId,
                    'product_id' => $productId,
                    'quantity' => Decimal::multiply($level->quantity, '-1'),
                ];
            },
        ));
    }
}

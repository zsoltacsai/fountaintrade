<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools\Builtin;

use FountainTrade\Ai\Proposals\Actions\StockAdjustment;
use FountainTrade\Ai\Proposals\InvalidProposal;
use FountainTrade\Ai\Proposals\ProposalRefused;
use FountainTrade\Ai\Proposals\ProposalService;
use FountainTrade\Ai\Tools\ActiveCall;
use FountainTrade\Ai\Tools\DataCategory;
use FountainTrade\Ai\Tools\InvalidToolInput;
use FountainTrade\Ai\Tools\Tool;
use FountainTrade\Ai\Tools\ToolDefinition;
use FountainTrade\Ai\Tools\ToolOutput;
use FountainTrade\Ai\Tools\ToolRisk;

final readonly class ProposeStockAdjustment implements Tool
{
    public function __construct(private ProposalService $proposals, private ActiveCall $call) {}

    public static function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'propose_stock_adjustment',
            description: 'Propose a stock correction for one product at one location (identifiers from search_products and get_stock_levels). The quantity is the signed change, for example "-3" or "2.5", not the new total. Nothing changes until the user approves the proposal on the approval page; the proposal expires if it is not approved.',
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'location_id' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 2147483647],
                    'product_id' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 2147483647],
                    'quantity' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 14],
                ],
                'required' => ['location_id', 'product_id', 'quantity'],
                'additionalProperties' => false,
            ],
            permissions: [ProposalService::APPROVE_PERMISSION, 'inventory.stock.manage'],
            module: 'inventory',
            flag: ProposalService::FLAG,
            risk: ToolRisk::Write,
            category: DataCategory::Stock,
            outputFields: ['proposal_id', 'status', 'expires_at', 'awaiting_approval'],
            maxRows: 1,
        );
    }

    public function execute(array $input): ToolOutput
    {
        $principal = $this->call->principal();

        try {
            $proposal = $this->proposals->propose($principal, StockAdjustment::type(), $input);
        } catch (InvalidProposal $exception) {
            throw InvalidToolInput::fields($exception->fields);
        } catch (ProposalRefused $exception) {
            return ToolOutput::record([
                'proposal_id' => null,
                'status' => $exception->reason,
                'expires_at' => null,
                'awaiting_approval' => false,
            ]);
        }

        return ToolOutput::record([
            'proposal_id' => $proposal->id,
            'status' => $proposal->status->value,
            'expires_at' => $proposal->expires_at->toIso8601String(),
            'awaiting_approval' => true,
        ]);
    }
}

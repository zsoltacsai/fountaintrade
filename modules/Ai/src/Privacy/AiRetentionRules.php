<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Privacy;

use FountainTrade\Ai\Console\ExpireProposalsCommand;
use FountainTrade\Ai\Console\PruneToolCallsCommand;
use FountainTrade\Ai\Services\ProposalPruner;
use FountainTrade\Ai\Services\ToolCallPruner;
use FountainTrade\Core\Contracts\Privacy\RetentionAction;
use FountainTrade\Core\Contracts\Privacy\RetentionBasis;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionRule;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;

final readonly class AiRetentionRules implements RetentionRuleSource
{
    public const string TOOL_CALLS = 'ai.tool_calls';

    public const string PROPOSALS = 'ai.action_proposals';

    public function __construct(private ToolCallPruner $pruner, private ProposalPruner $proposals) {}

    public function rules(): array
    {
        return [
            new RetentionRule(
                self::TOOL_CALLS,
                'Ai',
                'AI tool call log (argument hashes and row counts, no content)',
                RetentionPeriodKind::Days,
                max(0, $this->pruner->configuredDays()),
                RetentionBasis::LegitimateInterest,
                RetentionAction::Delete,
                false,
                PruneToolCallsCommand::NAME,
            ),
            new RetentionRule(
                self::PROPOSALS,
                'Ai',
                'AI action proposals (encrypted parameters of a proposed, approved, rejected or expired action)',
                RetentionPeriodKind::Days,
                max(0, $this->proposals->configuredDays()),
                RetentionBasis::LegitimateInterest,
                RetentionAction::Delete,
                false,
                ExpireProposalsCommand::NAME,
            ),
        ];
    }
}

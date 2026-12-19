<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Privacy;

use FountainTrade\Ai\Console\PruneToolCallsCommand;
use FountainTrade\Ai\Services\ToolCallPruner;
use FountainTrade\Core\Contracts\Privacy\RetentionAction;
use FountainTrade\Core\Contracts\Privacy\RetentionBasis;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionRule;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;

final readonly class AiRetentionRules implements RetentionRuleSource
{
    public const string TOOL_CALLS = 'ai.tool_calls';

    public function __construct(private ToolCallPruner $pruner) {}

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
        ];
    }
}

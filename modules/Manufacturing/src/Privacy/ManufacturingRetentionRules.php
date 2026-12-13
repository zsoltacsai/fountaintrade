<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Privacy;

use FountainTrade\Core\Contracts\Privacy\RetentionAction;
use FountainTrade\Core\Contracts\Privacy\RetentionBasis;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionRule;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;

final readonly class ManufacturingRetentionRules implements RetentionRuleSource
{
    public function rules(): array
    {
        return [
            new RetentionRule(
                ExpiredCompletionAnonymizer::RULE_ID,
                'Manufacturing',
                'Completions and reversals (recorder reference and free-text reason)',
                RetentionPeriodKind::Accounting,
                null,
                RetentionBasis::LegalObligation,
                RetentionAction::Anonymize,
                true,
                'ft:retention:anonymize-expired',
            ),
            new RetentionRule(
                'manufacturing.orders',
                'Manufacturing',
                'Production orders (recorder reference, note and close reason)',
                RetentionPeriodKind::AccountLifetime,
                null,
                RetentionBasis::Contract,
                RetentionAction::Anonymize,
                false,
                null,
            ),
            new RetentionRule(
                'manufacturing.boms',
                'Manufacturing',
                'Bills of materials (name and notes)',
                RetentionPeriodKind::AccountLifetime,
                null,
                RetentionBasis::Contract,
                RetentionAction::Delete,
                false,
                null,
            ),
        ];
    }
}

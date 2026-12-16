<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Privacy;

use FountainTrade\Core\Contracts\Privacy\RetentionAction;
use FountainTrade\Core\Contracts\Privacy\RetentionBasis;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionRule;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;

final readonly class ChannelsRetentionRules implements RetentionRuleSource
{
    public function rules(): array
    {
        return [
            new RetentionRule(
                ExpiredOrderAnonymizer::RULE_ID,
                'Channels',
                'Imported webshop orders (buyer snapshot and buyer note)',
                RetentionPeriodKind::Accounting,
                null,
                RetentionBasis::LegalObligation,
                RetentionAction::Anonymize,
                true,
                null,
            ),
        ];
    }
}

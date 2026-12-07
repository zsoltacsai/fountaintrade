<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum RetentionBasis: string
{
    case LegalObligation = 'legal_obligation';
    case Contract = 'contract';
    case LegitimateInterest = 'legitimate_interest';
    case Consent = 'consent';
}

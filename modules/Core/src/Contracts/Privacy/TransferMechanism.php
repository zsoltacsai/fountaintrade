<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum TransferMechanism: string
{
    case StandardContractualClauses = 'scc';
    case UkAddendum = 'uk_addendum';
    case ContractualTerms = 'contractual_terms';
}

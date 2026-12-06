<?php

declare(strict_types=1);

namespace FountainTrade\Import\Support;

enum ImportPhase: string
{
    case Validate = 'validate';
    case DryRun = 'dry_run';
    case Apply = 'apply';
    case Revert = 'revert';
}

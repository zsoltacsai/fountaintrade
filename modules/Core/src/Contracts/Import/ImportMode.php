<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

enum ImportMode: string
{
    case Plan = 'plan';
    case DryRun = 'dry_run';
    case Apply = 'apply';
    case Revert = 'revert';
}

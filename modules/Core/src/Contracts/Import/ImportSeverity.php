<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

enum ImportSeverity: string
{
    case Error = 'error';
    case Warning = 'warning';
}

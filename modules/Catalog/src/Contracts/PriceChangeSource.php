<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

enum PriceChangeSource: string
{
    case Manual = 'manual';
    case Import = 'import';
    case ImportRevert = 'import_revert';
}

<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Vat;

enum VatRoundingStrategy: string
{
    case PerLine = 'per_line';
    case Aggregate = 'aggregate';
}

<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

enum PriceBasis: string
{
    case Gross = 'gross';
    case Net = 'net';
    case StoreDeclared = 'store_declared';
}

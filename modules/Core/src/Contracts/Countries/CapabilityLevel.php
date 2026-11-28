<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Countries;

enum CapabilityLevel: string
{
    case Full = 'full';
    case Commercial = 'commercial';
    case Planned = 'planned';
}

<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

enum ConnectionMode: string
{
    case Shadow = 'shadow';
    case Live = 'live';
}

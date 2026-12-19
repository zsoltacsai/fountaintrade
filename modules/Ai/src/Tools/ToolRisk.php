<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

enum ToolRisk: string
{
    case Read = 'read';
    case ReadPersonal = 'read_personal';
    case Write = 'write';
}

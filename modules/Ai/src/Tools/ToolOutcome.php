<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

enum ToolOutcome: string
{
    case Ok = 'ok';
    case Denied = 'denied';
    case Invalid = 'invalid';
    case Error = 'error';
    case Limited = 'limited';
}

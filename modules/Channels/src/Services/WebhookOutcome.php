<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

enum WebhookOutcome
{
    case NotFound;
    case TooLarge;
    case Ping;
    case InvalidSignature;
    case Ignored;
    case Accepted;
    case Duplicate;
}

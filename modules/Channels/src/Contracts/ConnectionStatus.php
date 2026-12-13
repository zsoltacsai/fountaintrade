<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

enum ConnectionStatus: string
{
    case Pending = 'pending';
    case Paired = 'paired';
    case Active = 'active';
    case Paused = 'paused';
    case Degraded = 'degraded';
    case AuthFailed = 'auth_failed';
    case Revoked = 'revoked';
}

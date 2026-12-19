<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

enum ModelFailureKind: string
{
    case Timeout = 'timeout';
    case Network = 'network';
    case RateLimited = 'rate_limited';
    case Unauthorized = 'unauthorized';
    case BadRequest = 'bad_request';
    case Server = 'server';
    case InvalidResponse = 'invalid_response';
}

<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

enum PushStatus: string
{
    case Ok = 'ok';
    case Retryable = 'retryable';
    case Rejected = 'rejected';
}

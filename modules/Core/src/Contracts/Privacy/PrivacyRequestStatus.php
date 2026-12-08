<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum PrivacyRequestStatus: string
{
    case Open = 'open';
    case Completed = 'completed';
    case Rejected = 'rejected';

    public function isClosed(): bool
    {
        return $this !== self::Open;
    }
}

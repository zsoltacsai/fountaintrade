<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

enum NavOutcomeKind: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Transient = 'transient';
    case Unknown = 'unknown';
    case Found = 'found';
    case Conflict = 'conflict';
    case NotFound = 'not_found';
}

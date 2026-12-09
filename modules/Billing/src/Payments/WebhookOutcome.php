<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

enum WebhookOutcome
{
    case UnknownProvider;
    case Rejected;
    case Accepted;
    case Duplicate;
}

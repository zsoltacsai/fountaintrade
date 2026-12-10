<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use FountainTrade\Billing\Models\WebhookEvent;

final readonly class DuplicateSubscriptionAlerts
{
    public const string CODE = 'duplicate_subscription';

    public function open(): int
    {
        return WebhookEvent::query()
            ->where('status', WebhookEvent::FAILED)
            ->where('error_code', self::CODE)
            ->count();
    }
}

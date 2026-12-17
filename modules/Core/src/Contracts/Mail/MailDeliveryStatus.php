<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

enum MailDeliveryStatus: string
{
    case Sent = 'sent';
    case Delayed = 'delayed';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Suppressed = 'suppressed';
    case Bounced = 'bounced';
    case Complained = 'complained';

    public function rank(): int
    {
        return match ($this) {
            self::Sent => 1,
            self::Delayed => 2,
            self::Delivered => 3,
            self::Failed, self::Suppressed => 4,
            self::Bounced => 5,
            self::Complained => 6,
        };
    }

    public function isFinal(): bool
    {
        return $this->rank() >= self::Delivered->rank();
    }
}

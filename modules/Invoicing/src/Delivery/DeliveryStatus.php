<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Delivery;

use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;

enum DeliveryStatus: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Delayed = 'delayed';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Suppressed = 'suppressed';
    case Bounced = 'bounced';
    case Complained = 'complained';

    public static function fromMail(MailDeliveryStatus $status): self
    {
        return match ($status) {
            MailDeliveryStatus::Sent => self::Sent,
            MailDeliveryStatus::Delayed => self::Delayed,
            MailDeliveryStatus::Delivered => self::Delivered,
            MailDeliveryStatus::Failed => self::Failed,
            MailDeliveryStatus::Suppressed => self::Suppressed,
            MailDeliveryStatus::Bounced => self::Bounced,
            MailDeliveryStatus::Complained => self::Complained,
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Queued => 0,
            self::Sending => 1,
            self::Sent => 2,
            self::Delayed => 3,
            self::Delivered => 4,
            self::Failed, self::Suppressed => 5,
            self::Bounced => 6,
            self::Complained => 7,
        };
    }

    public function isInProgress(): bool
    {
        return $this === self::Queued || $this === self::Sending;
    }

    public function isProblem(): bool
    {
        return in_array($this, [self::Failed, self::Suppressed, self::Bounced, self::Complained], true);
    }
}

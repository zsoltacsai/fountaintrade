<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Delivery;

use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;

enum DeliveryStatus: string
{
    case Queued = 'queued';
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
            self::Sent => 1,
            self::Delayed => 2,
            self::Delivered => 3,
            self::Failed, self::Suppressed => 4,
            self::Bounced => 5,
            self::Complained => 6,
        };
    }

    public function isProblem(): bool
    {
        return in_array($this, [self::Failed, self::Suppressed, self::Bounced, self::Complained], true);
    }
}

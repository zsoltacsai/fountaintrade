<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

enum MailDeliveryStatus: string
{
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Delayed = 'delayed';
    case Bounced = 'bounced';
    case Complained = 'complained';
    case Failed = 'failed';
    case Suppressed = 'suppressed';

    public function isFinal(): bool
    {
        return in_array($this, [self::Delivered, self::Bounced, self::Complained, self::Failed, self::Suppressed], true);
    }
}

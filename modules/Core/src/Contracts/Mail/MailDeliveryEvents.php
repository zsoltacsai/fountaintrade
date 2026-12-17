<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

interface MailDeliveryEvents
{
    public function record(MailProviderEvent $event): bool;
}

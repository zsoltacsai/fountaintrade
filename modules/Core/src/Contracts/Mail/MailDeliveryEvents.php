<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

interface MailDeliveryEvents
{
    /**
     * A message's status only moves forward in the order of MailDeliveryStatus::rank(): an event that does not
     * outrank an already recorded one is stored but stale and announces nothing; a repeated event id is a duplicate.
     */
    public function record(MailProviderEvent $event): MailEventOutcome;
}

<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

use Carbon\CarbonImmutable;
use SensitiveParameter;

final readonly class MailProviderEvent
{
    /**
     * @param  list<string>  $recipients
     */
    public function __construct(
        public string $providerEventId,
        public string $providerMessageId,
        public ?string $reference,
        public MailDeliveryStatus $status,
        public CarbonImmutable $occurredAt,
        #[SensitiveParameter] public array $recipients = [],
        public bool $permanent = false,
        public ?string $detail = null,
    ) {}
}

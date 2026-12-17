<?php

declare(strict_types=1);

namespace FountainTrade\Core\Events;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;

final readonly class MailDeliveryStatusChanged
{
    /**
     * @param  list<string>  $recipientHashes
     */
    public function __construct(
        public string $providerEventId,
        public string $providerMessageId,
        public ?string $reference,
        public MailDeliveryStatus $status,
        public array $recipientHashes,
        public bool $permanent,
        public ?string $detail,
        public CarbonImmutable $occurredAt,
    ) {}

    /**
     * @return array{provider_message_id: string, reference: string|null, status: string, permanent: bool}
     */
    public function toAuditContext(): array
    {
        return [
            'provider_message_id' => $this->providerMessageId,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'permanent' => $this->permanent,
        ];
    }
}

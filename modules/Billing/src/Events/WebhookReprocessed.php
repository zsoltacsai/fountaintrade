<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Events;

use Carbon\CarbonImmutable;

final readonly class WebhookReprocessed implements BillingAuditEvent
{
    public function __construct(
        public int $webhookEventId,
        public string $provider,
        public string $eventType,
        public string $previousStatus,
        public int $actorId,
        public string $reason,
        public CarbonImmutable $occurredAt,
    ) {}

    public function auditAction(): string
    {
        return 'billing.webhook.reprocessed';
    }

    public function auditTenantId(): ?int
    {
        return null;
    }

    public function auditActorId(): int
    {
        return $this->actorId;
    }

    public function auditSubjectType(): string
    {
        return 'billing_webhook_event';
    }

    public function auditSubjectId(): int
    {
        return $this->webhookEventId;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->occurredAt;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAuditContext(): array
    {
        return [
            'provider' => $this->provider,
            'event_type' => $this->eventType,
            'previous_status' => $this->previousStatus,
            'actor_id' => $this->actorId,
            'reason' => $this->reason,
        ];
    }
}

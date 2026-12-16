<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Listeners;

use FountainTrade\Channels\Events\ChannelOrderApproved;
use FountainTrade\Channels\Events\ChannelOrderRejected;
use FountainTrade\Channels\Events\ConnectionChanged;
use FountainTrade\Channels\Events\ProductLinksChanged;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordChannelsAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(ChannelOrderApproved|ChannelOrderRejected|ConnectionChanged|ProductLinksChanged $event): void
    {
        try {
            $action = match (true) {
                $event instanceof ChannelOrderApproved => 'channels.order.approved',
                $event instanceof ChannelOrderRejected => 'channels.order.rejected',
                $event instanceof ConnectionChanged => 'channels.connection.'.$event->action,
                default => 'channels.links.'.$event->action,
            };

            $this->audit->record(new AuditEntry(
                action: $action,
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: $event instanceof ChannelOrderApproved || $event instanceof ChannelOrderRejected ? 'channels_order' : 'channels_connection',
                subjectId: $event instanceof ChannelOrderApproved || $event instanceof ChannelOrderRejected ? $event->orderId : $event->connectionId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ));
        } catch (Throwable $exception) {
            $this->logger->error('audit.event_failed', [
                'event' => $event::class,
                'error' => $exception::class,
            ]);
        }
    }
}

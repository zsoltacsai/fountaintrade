<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Listeners;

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

    public function handle(ConnectionChanged|ProductLinksChanged $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: ($event instanceof ConnectionChanged ? 'channels.connection.' : 'channels.links.').$event->action,
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'channels_connection',
                subjectId: $event->connectionId,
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

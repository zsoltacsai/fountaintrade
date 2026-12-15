<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Listeners;

use FountainTrade\Cash\Events\CashMovementRecorded;
use FountainTrade\Cash\Events\CashRegisterCreated;
use FountainTrade\Cash\Events\CashSessionClosed;
use FountainTrade\Cash\Events\CashSessionOpened;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordCashAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(CashRegisterCreated|CashSessionOpened|CashSessionClosed|CashMovementRecorded $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $this->action($event),
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: match (true) {
                    $event instanceof CashRegisterCreated => 'cash_register',
                    $event instanceof CashSessionOpened, $event instanceof CashSessionClosed => 'cash_session',
                    default => 'cash_movement',
                },
                subjectId: match (true) {
                    $event instanceof CashRegisterCreated => $event->registerId,
                    $event instanceof CashSessionOpened, $event instanceof CashSessionClosed => $event->sessionId,
                    default => $event->movementId,
                },
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ));
        } catch (Throwable $exception) {
            $this->logger->error('audit.event_failed', [
                'event' => $event::class,
                'action' => $this->action($event),
                'tenant_id' => $event->tenantId,
                'context' => $event->toAuditContext(),
                'error' => $exception::class,
            ]);
        }
    }

    private function action(CashRegisterCreated|CashSessionOpened|CashSessionClosed|CashMovementRecorded $event): string
    {
        return match (true) {
            $event instanceof CashRegisterCreated => 'cash.register.created',
            $event instanceof CashSessionOpened => 'cash.session.opened',
            $event instanceof CashSessionClosed => 'cash.session.closed',
            $event instanceof CashMovementRecorded => 'cash.movement.recorded',
        };
    }
}

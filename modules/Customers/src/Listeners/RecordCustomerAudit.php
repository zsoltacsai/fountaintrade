<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Customers\Events\CustomerCreated;
use FountainTrade\Customers\Events\CustomerDeleted;
use FountainTrade\Customers\Events\CustomerUpdated;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordCustomerAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(CustomerCreated|CustomerUpdated|CustomerDeleted $event): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $this->action($event),
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'customers_customer',
                subjectId: $event->customerId,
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

    private function action(CustomerCreated|CustomerUpdated|CustomerDeleted $event): string
    {
        return match (true) {
            $event instanceof CustomerCreated => 'customers.customer.created',
            $event instanceof CustomerUpdated => 'customers.customer.updated',
            $event instanceof CustomerDeleted => 'customers.customer.deleted',
        };
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Events;

use Carbon\CarbonImmutable;

interface BillingAuditEvent
{
    public function auditAction(): string;

    public function auditTenantId(): ?int;

    public function auditActorId(): ?int;

    public function auditSubjectType(): string;

    public function auditSubjectId(): int|string|null;

    public function occurredAt(): CarbonImmutable;

    /**
     * @return array<string, mixed>
     */
    public function toAuditContext(): array;
}

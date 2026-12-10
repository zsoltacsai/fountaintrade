<?php

declare(strict_types=1);

namespace FountainTrade\Core\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Features\FeatureScopeType;
use FountainTrade\Core\Events\FeatureFlagChanged;
use FountainTrade\Core\Events\PlanChanged;
use FountainTrade\Core\Events\RoleAssigned;
use FountainTrade\Core\Events\RoleRevoked;
use FountainTrade\Core\Events\TenantAccessModeChanged;
use FountainTrade\Core\Events\TenantCreated;
use FountainTrade\Core\Events\TenantEntitlementOverridden;
use FountainTrade\Core\Events\TenantInvitationAccepted;
use FountainTrade\Core\Events\TenantInvitationCreated;
use FountainTrade\Core\Events\TenantInvitationResent;
use FountainTrade\Core\Events\TenantInvitationRevoked;
use FountainTrade\Core\Events\TenantModuleEntitlementChanged;
use FountainTrade\Core\Events\TenantProfileUpdated;
use FountainTrade\Core\Events\TenantSwitched;
use FountainTrade\Core\Events\TwoFactorReset;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordAuditEvent
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    public function handle(object $event): void
    {
        try {
            $entry = $this->entry($event);

            if ($entry instanceof AuditEntry) {
                $this->audit->record($entry);
            }
        } catch (Throwable $exception) {
            $this->logger->error('audit.event_failed', [
                'event' => $event::class,
                'error' => $exception::class,
            ]);
        }
    }

    private function entry(object $event): ?AuditEntry
    {
        return match (true) {
            $event instanceof FeatureFlagChanged => new AuditEntry(
                action: 'feature_flag.changed',
                tenantId: $event->scope->type === FeatureScopeType::Tenant ? (int) $event->scope->id : null,
                actorType: 'system',
                subjectType: 'feature_flag',
                subjectId: $event->flag,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TenantInvitationCreated => new AuditEntry(
                action: 'tenant.invitation.created',
                tenantId: $event->tenantId,
                actorId: $event->invitedBy,
                subjectType: 'tenant_invitation',
                subjectId: $event->invitationId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TenantInvitationResent => new AuditEntry(
                action: 'tenant.invitation.resent',
                tenantId: $event->tenantId,
                actorId: $event->resentBy,
                subjectType: 'tenant_invitation',
                subjectId: $event->invitationId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TenantInvitationAccepted => new AuditEntry(
                action: 'tenant.invitation.accepted',
                tenantId: $event->tenantId,
                actorId: $event->userId,
                subjectType: 'tenant_invitation',
                subjectId: $event->invitationId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TenantInvitationRevoked => new AuditEntry(
                action: 'tenant.invitation.revoked',
                tenantId: $event->tenantId,
                actorId: $event->revokedBy,
                subjectType: 'tenant_invitation',
                subjectId: $event->invitationId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof RoleAssigned => new AuditEntry(
                action: 'role.assigned',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'user',
                subjectId: $event->userId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof RoleRevoked => new AuditEntry(
                action: 'role.revoked',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'user',
                subjectId: $event->userId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TwoFactorReset => new AuditEntry(
                action: 'auth.two_factor.reset',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'user',
                subjectId: $event->userId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TenantSwitched => new AuditEntry(
                action: 'tenant.switched',
                tenantId: $event->tenantId,
                actorId: $event->userId,
                subjectType: 'tenant',
                subjectId: $event->tenantId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TenantCreated => new AuditEntry(
                action: 'tenant.created',
                tenantId: $event->tenantId,
                actorId: $event->userId,
                subjectType: 'tenant',
                subjectId: $event->tenantId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TenantProfileUpdated => new AuditEntry(
                action: 'tenant.profile.updated',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                subjectType: 'tenant_profile',
                subjectId: $event->tenantId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof PlanChanged => new AuditEntry(
                action: 'plan.changed',
                tenantId: $event->tenantId,
                actorType: $event->actor === null ? null : 'system',
                subjectType: 'tenant',
                subjectId: $event->tenantId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TenantModuleEntitlementChanged => new AuditEntry(
                action: 'tenant.module.changed',
                tenantId: $event->tenantId,
                actorType: $event->actor === null ? null : 'system',
                subjectType: 'module',
                subjectId: $event->module,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TenantEntitlementOverridden => new AuditEntry(
                action: 'tenant.entitlement.overridden',
                tenantId: $event->tenantId,
                actorType: $event->actor === null ? null : 'system',
                subjectType: 'entitlement_override',
                subjectId: $event->type.'.'.$event->key,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TenantAccessModeChanged => new AuditEntry(
                action: 'tenant.access_mode.changed',
                tenantId: $event->tenantId,
                actorId: $event->actorId,
                actorType: $event->actorId === null ? 'system' : null,
                subjectType: 'tenant',
                subjectId: $event->tenantId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            default => null,
        };
    }
}

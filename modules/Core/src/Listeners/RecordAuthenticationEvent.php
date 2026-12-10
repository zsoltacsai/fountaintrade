<?php

declare(strict_types=1);

namespace FountainTrade\Core\Listeners;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Events\TwoFactorLockedOut;
use FountainTrade\Core\Events\TwoFactorRecoveryCodeUsed;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class RecordAuthenticationEvent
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
            $this->logger->error('audit.auth_event_failed', [
                'event' => $event::class,
                'error' => $exception::class,
            ]);
        }
    }

    private function entry(object $event): ?AuditEntry
    {
        return match (true) {
            $event instanceof Login => new AuditEntry(
                action: 'auth.login',
                actorId: $this->userId($event->user),
                subjectType: 'user',
                subjectId: $this->userId($event->user),
                context: ['guard' => $this->guard($event->guard), 'remember' => (bool) $event->remember],
            ),
            $event instanceof Logout => new AuditEntry(
                action: 'auth.logout',
                actorId: $this->userId($event->user),
                subjectType: 'user',
                subjectId: $this->userId($event->user),
                context: ['guard' => $this->guard($event->guard)],
            ),
            $event instanceof Failed => new AuditEntry(
                action: 'auth.failed',
                actorId: $this->userId($event->user),
                subjectType: $this->userId($event->user) === null ? null : 'user',
                subjectId: $this->userId($event->user),
                context: $this->failedContext($event),
            ),
            $event instanceof TwoFactorAuthenticationFailed => $this->twoFactorEntry('auth.two_factor.failed', $event->user),
            $event instanceof TwoFactorAuthenticationEnabled => $this->twoFactorEntry('auth.two_factor.enrollment_started', $event->user),
            $event instanceof TwoFactorAuthenticationConfirmed => $this->twoFactorEntry('auth.two_factor.enabled', $event->user),
            $event instanceof TwoFactorAuthenticationDisabled => $this->twoFactorEntry('auth.two_factor.disabled', $event->user),
            $event instanceof RecoveryCodesGenerated => $this->twoFactorEntry('auth.two_factor.recovery_codes_regenerated', $event->user),
            $event instanceof TwoFactorRecoveryCodeUsed => new AuditEntry(
                action: 'auth.two_factor.recovery_code_used',
                actorId: $event->userId,
                subjectType: 'user',
                subjectId: $event->userId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            $event instanceof TwoFactorLockedOut => new AuditEntry(
                action: 'auth.two_factor.locked_out',
                actorId: $event->userId,
                subjectType: 'user',
                subjectId: $event->userId,
                context: $event->toAuditContext(),
                occurredAt: $event->occurredAt,
            ),
            default => null,
        };
    }

    private function twoFactorEntry(string $action, mixed $user): AuditEntry
    {
        return new AuditEntry(
            action: $action,
            actorId: $this->userId($user),
            subjectType: 'user',
            subjectId: $this->userId($user),
        );
    }

    /**
     * @return array{guard: string|null, email_hash?: string}
     */
    private function failedContext(Failed $event): array
    {
        $context = ['guard' => $this->guard($event->guard)];
        $email = $event->credentials['email'] ?? null;

        if (is_string($email) && $email !== '') {
            $context['email_hash'] = hash('sha256', Str::lower(trim($email)));
        }

        return $context;
    }

    private function userId(mixed $user): ?int
    {
        if (! $user instanceof Authenticatable) {
            return null;
        }

        $id = $user->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : null;
    }

    private function guard(mixed $guard): ?string
    {
        return is_string($guard) && $guard !== '' ? $guard : null;
    }
}

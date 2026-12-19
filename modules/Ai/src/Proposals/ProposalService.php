<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Proposals;

use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Ai\Models\ActionProposal;
use FountainTrade\Ai\Notifications\ProposalNotice;
use FountainTrade\Ai\Tools\Principal;
use FountainTrade\Ai\Tools\ToolRisk;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Audit\AuditOrigin;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final readonly class ProposalService
{
    public const string FLAG = 'ai.actions';

    public const string APPROVE_PERMISSION = 'ai.actions.approve';

    public const int DEFAULT_TTL_HOURS = 24;

    public const int DEFAULT_MAX_PENDING = 20;

    public function __construct(
        private ProposalActions $actions,
        private ManagesTenantContext $tenants,
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantPermissions $permissions,
        private AuditLog $audit,
        private NotificationCenter $notifications,
        private ConnectionInterface $database,
        private ConfigRepository $config,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws InvalidProposal
     * @throws ProposalRefused
     */
    public function propose(Principal $principal, string $type, array $payload): ActionProposal
    {
        return $this->tenants->runAs($principal->tenantId, function () use ($principal, $type, $payload): ActionProposal {
            $action = $this->actions->find($type) ?? throw new ProposalRefused('unknown_action');
            $normalised = $action->normalise($payload);
            $hash = $this->hash($type, $normalised);

            /** @var array{0: ActionProposal, 1: bool} $result */
            $result = $this->database->transaction(function () use ($principal, $type, $normalised, $hash): array {
                User::query()->whereKey($principal->userId)->lockForUpdate()->value('id');

                $existing = ActionProposal::query()
                    ->where('tenant_id', $principal->tenantId)
                    ->where('user_id', $principal->userId)
                    ->where('payload_hash', $hash)
                    ->where('status', ProposalStatus::Pending->value)
                    ->where('expires_at', '>', CarbonImmutable::now())
                    ->first();

                if ($existing instanceof ActionProposal) {
                    return [$existing, false];
                }

                if ($this->pendingCount($principal->tenantId, $principal->userId) >= $this->maxPending()) {
                    throw new ProposalRefused('too_many_pending');
                }

                $proposal = ActionProposal::query()->create([
                    'tenant_id' => $principal->tenantId,
                    'user_id' => $principal->userId,
                    'conversation_id' => $principal->conversationId,
                    'action' => $type,
                    'payload' => $normalised,
                    'payload_hash' => $hash,
                    'status' => ProposalStatus::Pending->value,
                    'expires_at' => CarbonImmutable::now()->addHours($this->ttlHours()),
                    'request_id' => $principal->requestId ?? (string) Str::uuid(),
                ]);

                $this->record('ai.proposal.created', $proposal, $principal->userId, ['action' => $type]);

                return [$proposal, true];
            });

            [$proposal, $created] = $result;

            if ($created) {
                $this->notify($principal->userId, $principal->tenantId);
            }

            return $proposal;
        });
    }

    /**
     * @param  array<string, mixed>|Closure(): array<string, mixed>  $payload
     *
     * @throws InvalidProposal
     * @throws ProposalRefused
     */
    public function proposeAs(int $tenantId, User $user, string $type, array|Closure $payload): ActionProposal
    {
        return $this->tenants->runAs($tenantId, function () use ($tenantId, $user, $type, $payload): ActionProposal {
            $action = $this->actions->find($type) ?? throw new ProposalRefused('unknown_action');
            $this->assertMayDecide($tenantId, $user, $action);

            return $this->propose(
                new Principal($user->id, $tenantId, [ToolRisk::Read, ToolRisk::Write]),
                $type,
                $payload instanceof Closure ? $payload() : $payload,
            );
        });
    }

    /**
     * @throws ProposalRefused
     */
    public function approve(int $tenantId, int $proposalId, User $approver): ActionProposal
    {
        return $this->tenants->runAs($tenantId, function () use ($tenantId, $proposalId, $approver): ActionProposal {
            try {
                return $this->database->transaction(fn (): ActionProposal => $this->execute($tenantId, $proposalId, $approver));
            } catch (ProposalCannotRun $exception) {
                if ($exception->closesAs instanceof ProposalStatus) {
                    $this->close($tenantId, $proposalId, $exception->closesAs, $approver->id, $exception->reason);
                }

                throw new ProposalRefused($exception->reason);
            }
        });
    }

    /**
     * @throws ProposalRefused
     */
    public function reject(int $tenantId, int $proposalId, User $approver): ActionProposal
    {
        return $this->tenants->runAs($tenantId, function () use ($tenantId, $proposalId, $approver): ActionProposal {
            $this->assertMayDecide($tenantId, $approver);

            $proposal = ActionProposal::query()->where('tenant_id', $tenantId)->whereKey($proposalId)->first();

            if (! $proposal instanceof ActionProposal || $proposal->user_id !== $approver->id) {
                throw new ProposalRefused('not_found');
            }

            if (! $this->close($tenantId, $proposalId, ProposalStatus::Rejected, $approver->id, null)) {
                throw new ProposalRefused('not_pending');
            }

            return $proposal->refresh();
        });
    }

    /**
     * @return array<string, scalar|null>
     */
    public function preview(ActionProposal $proposal): array
    {
        $action = $this->actions->find($proposal->action);

        return $action instanceof ProposalAction ? $action->preview($proposal->payload) : [];
    }

    private function execute(int $tenantId, int $proposalId, User $approver): ActionProposal
    {
        $proposal = ActionProposal::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($proposalId)
            ->lockForUpdate()
            ->first();

        if (! $proposal instanceof ActionProposal || $proposal->user_id !== $approver->id) {
            throw new ProposalRefused('not_found');
        }

        if ($proposal->status !== ProposalStatus::Pending) {
            throw new ProposalRefused('not_pending');
        }

        if ($proposal->expires_at->isPast()) {
            throw new ProposalCannotRun('expired', ProposalStatus::Expired);
        }

        $action = $this->actions->find($proposal->action) ?? throw new ProposalCannotRun('unknown_action');

        $this->assertMayDecide($tenantId, $approver, $action);

        $resultId = $action->execute($proposal, $proposal->payload, $approver);

        $proposal->forceFill([
            'status' => ProposalStatus::Executed->value,
            'decided_by' => $approver->id,
            'decided_at' => CarbonImmutable::now(),
            'result_id' => $resultId,
        ])->save();

        $this->record('ai.proposal.executed', $proposal, $approver->id, ['action' => $proposal->action, 'result_id' => $resultId]);

        return $proposal;
    }

    private function assertMayDecide(int $tenantId, User $approver, ?ProposalAction $action = null): void
    {
        $context = new FeatureContext($tenantId, $approver->id);

        if (! $this->features->active(self::FLAG, $context) || ! $this->features->active(ToolRunner::FLAG, $context)) {
            throw new ProposalRefused('feature_disabled');
        }

        foreach (array_unique([ToolRunner::MODULE, $action?->module() ?? ToolRunner::MODULE]) as $module) {
            if (! $this->entitlements->hasModule($module)) {
                throw new ProposalRefused('module_not_entitled');
            }
        }

        $this->permissions->forget();

        foreach (array_filter([self::APPROVE_PERMISSION, $action?->permission()]) as $permission) {
            if (! $this->permissions->allows($approver, $permission)) {
                throw new ProposalRefused('permission_denied');
            }
        }
    }

    private function close(int $tenantId, int $proposalId, ProposalStatus $status, int $deciderId, ?string $reason): bool
    {
        $changed = ActionProposal::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($proposalId)
            ->where('status', ProposalStatus::Pending->value)
            ->update([
                'status' => $status->value,
                'decided_by' => $deciderId,
                'decided_at' => CarbonImmutable::now(),
                'failure_reason' => $reason === null ? null : mb_substr($reason, 0, 40),
                'updated_at' => CarbonImmutable::now(),
            ]);

        if ($changed === 0) {
            return false;
        }

        $proposal = ActionProposal::query()->where('tenant_id', $tenantId)->whereKey($proposalId)->first();

        if ($proposal instanceof ActionProposal) {
            $this->record('ai.proposal.'.$status->value, $proposal, $deciderId, ['action' => $proposal->action, 'reason' => $reason]);
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, ActionProposal $proposal, int $actorId, array $context): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $proposal->tenant_id,
            actorId: $actorId,
            subjectType: 'ai_action_proposal',
            subjectId: $proposal->id,
            context: array_filter($context, static fn (mixed $value): bool => $value !== null),
            origin: AuditOrigin::Ai,
        ));
    }

    private function notify(int $userId, int $tenantId): void
    {
        try {
            $user = User::query()->find($userId);

            if ($user instanceof User) {
                $this->notifications->send($user, new ProposalNotice, $tenantId);
            }
        } catch (Throwable $exception) {
            Log::warning('ai.proposal_notice_failed', ['exception' => $exception::class]);
        }
    }

    private function pendingCount(int $tenantId, int $userId): int
    {
        return ActionProposal::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', ProposalStatus::Pending->value)
            ->where('expires_at', '>', CarbonImmutable::now())
            ->count();
    }

    private function ttlHours(): int
    {
        $hours = $this->config->get('ai.proposals.ttl_hours', self::DEFAULT_TTL_HOURS);

        return is_int($hours) && $hours > 0 ? $hours : self::DEFAULT_TTL_HOURS;
    }

    private function maxPending(): int
    {
        $max = $this->config->get('ai.proposals.max_pending', self::DEFAULT_MAX_PENDING);

        return is_int($max) && $max > 0 ? $max : self::DEFAULT_MAX_PENDING;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hash(string $type, array $payload): string
    {
        ksort($payload);
        $key = $this->config->get('app.key');

        return hash_hmac('sha256', $type.'|'.json_encode($payload, JSON_THROW_ON_ERROR), is_string($key) ? $key : '');
    }
}

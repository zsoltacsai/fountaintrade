<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Ai\Proposals\ProposalStatus;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Audit\AuditOrigin;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class ProposalPruner
{
    public const int DEFAULT_DAYS = 90;

    private const int CHUNK = 500;

    public function __construct(
        private ConnectionInterface $database,
        private ConfigRepository $config,
        private AuditLog $audit,
    ) {}

    public function configuredDays(): int
    {
        $days = $this->config->get('ai.proposals.retention_days', self::DEFAULT_DAYS);

        return is_int($days) ? $days : self::DEFAULT_DAYS;
    }

    public function expire(): int
    {
        $now = CarbonImmutable::now()->format('Y-m-d H:i:s');
        $expired = 0;

        do {
            $rows = $this->database->table('ai_action_proposals')
                ->where('status', ProposalStatus::Pending->value)
                ->where('expires_at', '<=', $now)
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get(['id', 'tenant_id', 'user_id', 'action']);

            foreach ($rows as $row) {
                $changed = $this->database->table('ai_action_proposals')
                    ->where('id', $row->id)
                    ->where('status', ProposalStatus::Pending->value)
                    ->update(['status' => ProposalStatus::Expired->value, 'failure_reason' => 'expired', 'updated_at' => $now]);

                if ($changed === 1) {
                    $expired++;
                    $this->audited((int) $row->tenant_id, (int) $row->user_id, (int) $row->id, (string) $row->action);
                }
            }
        } while (count($rows) === self::CHUNK);

        return $expired;
    }

    public function prune(int $days, bool $dryRun = false): int
    {
        $cutoff = CarbonImmutable::now()->subDays($days)->format('Y-m-d H:i:s');
        $query = fn () => $this->database->table('ai_action_proposals')
            ->where('status', '!=', ProposalStatus::Pending->value)
            ->where('updated_at', '<', $cutoff);

        if ($dryRun) {
            return $query()->count();
        }

        $deleted = 0;

        do {
            $ids = $query()->orderBy('id')->limit(self::CHUNK)->pluck('id')->all();

            if ($ids !== []) {
                $deleted += $this->database->table('ai_action_proposals')->whereIn('id', $ids)->delete();
            }
        } while (count($ids) === self::CHUNK);

        return $deleted;
    }

    private function audited(int $tenantId, int $userId, int $proposalId, string $action): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: 'ai.proposal.expired',
                tenantId: $tenantId,
                actorId: $userId,
                subjectType: 'ai_action_proposal',
                subjectId: $proposalId,
                context: ['action' => $action],
                origin: AuditOrigin::Ai,
            ));
        } catch (Throwable $exception) {
            Log::warning('ai.proposal_expiry_audit_failed', ['exception' => $exception::class]);
        }
    }
}

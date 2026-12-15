<?php

declare(strict_types=1);

namespace FountainTrade\Core\Registration;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

final readonly class UnverifiedRegistrationPruner
{
    public const string AUDIT_ACTION = 'registration.expired';

    public function __construct(
        private DatabaseManager $database,
        private TenantDataPurge $purge,
        private Entitlements $entitlements,
        private AuditLog $audit,
    ) {}

    /**
     * @return array{expired: int, skipped: int}
     */
    public function prune(?CarbonImmutable $now = null, bool $dryRun = false): array
    {
        $now ??= CarbonImmutable::now();
        $expired = 0;
        $skipped = 0;

        foreach ($this->candidateIds($now) as $userId) {
            try {
                $tenantIds = $this->expire($userId, $now, $dryRun);
            } catch (Throwable $error) {
                report($error);
                $skipped++;

                continue;
            }

            if ($tenantIds === null) {
                $skipped++;

                continue;
            }

            $expired++;

            if ($dryRun) {
                continue;
            }

            foreach ($tenantIds as $tenantId) {
                $this->entitlements->forget($tenantId);
            }

            $this->audit->record(new AuditEntry(
                action: self::AUDIT_ACTION,
                actorType: 'system',
                subjectType: 'user',
                subjectId: $userId,
                context: ['workspaces_removed' => count($tenantIds)],
            ));
        }

        return ['expired' => $expired, 'skipped' => $skipped];
    }

    /**
     * @return list<int>
     */
    private function candidateIds(CarbonImmutable $now): array
    {
        return array_values(User::query()
            ->whereNull('email_verified_at')
            ->whereNotNull('registration_expires_at')
            ->where('registration_expires_at', '<=', $now)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * @return list<int>|null
     */
    private function expire(int $userId, CarbonImmutable $now, bool $dryRun): ?array
    {
        $plannedTenantIds = $this->membershipTenantIds($userId, false);

        return $this->database->transaction(function () use ($userId, $now, $dryRun, $plannedTenantIds): ?array {
            $tenants = $plannedTenantIds === []
                ? new Collection
                : Tenant::withTrashed()->whereIn('id', $plannedTenantIds)->orderBy('id')->lockForUpdate()->get();

            $user = User::query()->whereKey($userId)->lockForUpdate()->first();

            if (! $user instanceof User
                || $user->email_verified_at !== null
                || $user->registration_expires_at === null
                || $user->registration_expires_at->greaterThan($now)) {
                return null;
            }

            $tenantIds = $this->membershipTenantIds($userId, true);

            if ($tenantIds !== $plannedTenantIds) {
                return null;
            }

            if ($tenantIds !== [] && $this->hasOtherMembers($tenantIds, $userId)) {
                return null;
            }

            if ($dryRun) {
                return $tenantIds;
            }

            foreach ($tenantIds as $tenantId) {
                $this->purge->purge($tenantId);
            }

            foreach ($tenants as $tenant) {
                $tenant->forceDelete();
            }

            $this->database->table('password_reset_tokens')->where('email', $user->email)->delete();

            $user->delete();

            return $tenantIds;
        });
    }

    /**
     * @return list<int>
     */
    private function membershipTenantIds(int $userId, bool $locking): array
    {
        $query = $this->database->table('core_tenant_user')
            ->where('user_id', $userId)
            ->orderBy('tenant_id');

        if ($locking) {
            $query->lockForUpdate();
        }

        return array_values($query
            ->pluck('tenant_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * @param  list<int>  $tenantIds
     */
    private function hasOtherMembers(array $tenantIds, int $userId): bool
    {
        return $this->database->table('core_tenant_user')
            ->whereIn('tenant_id', $tenantIds)
            ->where('user_id', '!=', $userId)
            ->lockForUpdate()
            ->exists();
    }
}

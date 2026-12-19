<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Keys;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfile;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\InvoicingHu\Models\NavProductionApproval;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

final readonly class NavProductionApprovals
{
    public const string CONFIRMED_WITH_TAX_NUMBER = 'tax_number';

    public const string CONFIRMED_WITH_NAME = 'legal_name';

    public function __construct(
        private TenantContext $tenants,
        private TenantInvoiceProfileDirectory $sellers,
        private FeatureFlags $features,
        private TenantPermissions $permissions,
        private Entitlements $entitlements,
        private NavProductionWork $work,
        private AuditLog $audit,
    ) {}

    public function isApproved(int $tenantId): bool
    {
        return DB::table('invoicinghu_nav_production_approvals')
            ->where('tenant_id', $tenantId)
            ->whereNull('revoked_at')
            ->exists();
    }

    /**
     * @throws NavKeyRefused
     */
    public function status(User $actor): NavProductionApprovalStatus
    {
        [$tenantId, $profile] = $this->assertMayManage($actor);
        $approval = NavProductionApproval::query()->whereNull('revoked_at')->first();

        return new NavProductionApprovalStatus(
            platformEnabled: $this->platformEnabled(),
            approved: $approval !== null,
            approvedAt: $approval?->approved_at,
            legalName: $profile->legalName,
            taxNumber: $profile->taxNumber,
            openWork: $approval === null ? 0 : $this->work->openForTenant($tenantId),
        );
    }

    /**
     * @throws NavKeyRefused
     */
    public function approve(User $actor, #[SensitiveParameter] string $confirmation, #[SensitiveParameter] string $password, ?string $ip, ?string $userAgent): void
    {
        [$tenantId, $profile] = $this->assertMayChange($actor, $password);

        if (! $this->platformEnabled()) {
            throw NavKeyRefused::because(NavKeyRefused::UNAVAILABLE);
        }

        $confirmedWith = $this->confirmedWith($profile, $confirmation)
            ?? throw NavKeyRefused::because(NavKeyRefused::CONFIRMATION_MISMATCH);

        $changed = DB::transaction(function () use ($tenantId, $actor, $confirmedWith): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $approval = NavProductionApproval::query()->first() ?? new NavProductionApproval;

            if ($approval->exists && $approval->revoked_at === null) {
                return false;
            }

            $approval->fill([
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'confirmed_with' => $confirmedWith,
                'revoked_by' => null,
                'revoked_at' => null,
            ])->save();

            return true;
        });

        if ($changed) {
            $this->record('invoicing-hu.nav-production.approved', $tenantId, $actor, ['confirmed_with' => $confirmedWith], $ip, $userAgent);
        }
    }

    /**
     * @throws NavKeyRefused
     */
    public function revoke(User $actor, #[SensitiveParameter] string $password, ?string $ip, ?string $userAgent): void
    {
        [$tenantId] = $this->assertMayChange($actor, $password);

        $changed = DB::transaction(function () use ($tenantId, $actor): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $approval = NavProductionApproval::query()->whereNull('revoked_at')->first();

            if ($approval === null) {
                return false;
            }

            if ($this->work->openForTenant($tenantId) > 0) {
                throw NavKeyRefused::because(NavKeyRefused::PRODUCTION_WORK_OPEN);
            }

            $approval->fill(['revoked_by' => $actor->id, 'revoked_at' => now()])->save();

            return true;
        });

        if ($changed) {
            $this->record('invoicing-hu.nav-production.revoked', $tenantId, $actor, [], $ip, $userAgent);
        }
    }

    private function platformEnabled(): bool
    {
        return config('invoicing-hu.nav.production_enabled') === true;
    }

    private function confirmedWith(TenantInvoiceProfile $profile, #[SensitiveParameter] string $confirmation): ?string
    {
        $typed = trim($confirmation);

        if ($typed === '') {
            return null;
        }

        $taxDigits = preg_replace('/\D/', '', (string) $profile->taxNumber);
        $typedDigits = preg_replace('/\D/', '', $typed);

        if (is_string($taxDigits) && strlen($taxDigits) === 11 && $typedDigits === $taxDigits) {
            return self::CONFIRMED_WITH_TAX_NUMBER;
        }

        return hash_equals(mb_strtolower(trim($profile->legalName)), mb_strtolower($typed)) ? self::CONFIRMED_WITH_NAME : null;
    }

    /**
     * @return array{0: int, 1: TenantInvoiceProfile}
     *
     * @throws NavKeyRefused
     */
    private function assertMayManage(User $actor): array
    {
        $tenantId = $this->tenants->currentTenantId();
        $profile = $tenantId === null ? null : $this->sellers->current();

        if (
            $tenantId === null
            || $profile === null
            || $profile->countryCode !== NavKeyManager::COUNTRY
            || ! $this->features->active(NavKeyManager::FLAG, new FeatureContext($tenantId))
            || ! $this->entitlements->hasPlan()
            || ! $this->entitlements->hasModule(NavKeyManager::MODULE)
            || ! $this->permissions->allows($actor, NavKeyManager::PERMISSION)
        ) {
            throw NavKeyRefused::because(NavKeyRefused::UNAVAILABLE);
        }

        return [(int) $tenantId, $profile];
    }

    /**
     * @return array{0: int, 1: TenantInvoiceProfile}
     *
     * @throws NavKeyRefused
     */
    private function assertMayChange(User $actor, #[SensitiveParameter] string $password): array
    {
        $managed = $this->assertMayManage($actor);

        if (! $actor->hasEnabledTwoFactorAuthentication()) {
            throw NavKeyRefused::because(NavKeyRefused::TWO_FACTOR_REQUIRED);
        }

        if ($password === '' || ! Hash::check($password, (string) $actor->getAuthPassword())) {
            throw NavKeyRefused::because(NavKeyRefused::PASSWORD_INVALID);
        }

        return $managed;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, int $tenantId, User $actor, array $context, ?string $ip, ?string $userAgent): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'invoicing_hu_nav_production',
            subjectId: 'production',
            context: ['environment' => 'production', ...$context],
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: now()->toImmutable(),
        ));
    }
}

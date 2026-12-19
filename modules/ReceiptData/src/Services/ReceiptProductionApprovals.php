<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfile;
use FountainTrade\ReceiptData\Models\ReceiptProductionApproval;
use FountainTrade\ReceiptData\Models\ReceiptProductionCredential;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final readonly class ReceiptProductionApprovals
{
    public const string CONFIRMED_WITH_TAX_NUMBER = 'tax_number';

    public const string CONFIRMED_WITH_NAME = 'legal_name';

    public function __construct(
        private ReceiptProductionGate $gate,
        private ReceiptProductionWork $work,
        private AuditLog $audit,
    ) {}

    /**
     * @throws ReceiptProductionRefused
     */
    public function status(User $actor): ReceiptProductionApprovalStatus
    {
        [$tenantId, $profile] = $this->gate->assertMayManage($actor);
        $approval = ReceiptProductionApproval::query()->whereNull('revoked_at')->first();
        $credential = ReceiptProductionCredential::query()->first();

        return new ReceiptProductionApprovalStatus(
            platformEnabled: $this->gate->platformEnabled(),
            approved: $approval !== null,
            approvedAt: $approval?->approved_at,
            legalName: $profile->legalName,
            taxNumber: $profile->taxNumber,
            openWork: $approval === null ? 0 : $this->work->openForTenant($tenantId),
            credentialsConfigured: $credential !== null,
            credentialsVerifiedAt: $credential?->verified_at?->toImmutable(),
        );
    }

    /**
     * @throws ReceiptProductionRefused
     */
    public function approve(User $actor, #[SensitiveParameter] string $confirmation, #[SensitiveParameter] string $password, ?string $ip, ?string $userAgent): void
    {
        [$tenantId, $profile] = $this->gate->assertMayChange($actor, $password);

        if (! $this->gate->platformEnabled()) {
            throw ReceiptProductionRefused::because(ReceiptProductionRefused::UNAVAILABLE);
        }

        $confirmedWith = $this->confirmedWith($profile, $confirmation)
            ?? throw ReceiptProductionRefused::because(ReceiptProductionRefused::CONFIRMATION_MISMATCH);

        $changed = DB::transaction(function () use ($tenantId, $actor, $confirmedWith): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $approval = ReceiptProductionApproval::query()->first() ?? new ReceiptProductionApproval;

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
            $this->record('receipt_data.production_approval.approved', $tenantId, $actor, ['confirmed_with' => $confirmedWith], $ip, $userAgent);
        }
    }

    /**
     * @throws ReceiptProductionRefused
     */
    public function revoke(User $actor, #[SensitiveParameter] string $password, ?string $ip, ?string $userAgent): void
    {
        [$tenantId] = $this->gate->assertMayChange($actor, $password);

        $changed = DB::transaction(function () use ($tenantId, $actor): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $approval = ReceiptProductionApproval::query()->whereNull('revoked_at')->first();

            if ($approval === null) {
                return false;
            }

            if ($this->work->openForTenant($tenantId) > 0) {
                throw ReceiptProductionRefused::because(ReceiptProductionRefused::PRODUCTION_WORK_OPEN);
            }

            $approval->fill(['revoked_by' => $actor->id, 'revoked_at' => now()])->save();

            return true;
        });

        if ($changed) {
            $this->record('receipt_data.production_approval.revoked', $tenantId, $actor, [], $ip, $userAgent);
        }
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
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, int $tenantId, User $actor, array $context, ?string $ip, ?string $userAgent): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'receipt_data_production_approval',
            subjectId: 'production',
            context: ['environment' => 'production', ...$context],
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: now()->toImmutable(),
        ));
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Referrals;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Models\Referral;
use FountainTrade\Billing\Models\ReferralLink;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

final readonly class ReferralProgram
{
    public const string FLAG = 'billing.referrals';

    public function __construct(
        private ManagesTenantContext $tenants,
        private TenantInvoiceProfileDirectory $profiles,
        private FeatureFlags $features,
        private Dispatcher $events,
    ) {}

    public function enabled(): bool
    {
        return $this->features->active(self::FLAG, FeatureContext::platform());
    }

    public function linkFor(int $tenantId): ?ReferralLink
    {
        if (! $this->enabled()) {
            return null;
        }

        $existing = ReferralLink::query()->where('tenant_id', $tenantId)->first();

        if ($existing instanceof ReferralLink) {
            return $existing;
        }

        try {
            return ReferralLink::query()->create(['tenant_id' => $tenantId, 'code' => Str::lower(Str::random(12)), 'is_active' => true]);
        } catch (UniqueConstraintViolationException) {
            return ReferralLink::query()->where('tenant_id', $tenantId)->first();
        }
    }

    public function attribute(int $refereeTenantId, string $code, ?int $userId): string
    {
        if (! $this->enabled()) {
            return 'unavailable';
        }

        $link = ReferralLink::query()->where('code', Str::lower(trim($code)))->where('is_active', true)->first();

        if (! $link instanceof ReferralLink || $link->tenant_id === $refereeTenantId) {
            return 'invalid_code';
        }

        $subscription = Subscription::withoutTenantScope()->where('tenant_id', $refereeTenantId)->first();

        if ($subscription instanceof Subscription && $subscription->billing_mode->value === 'paid') {
            return 'already_paying';
        }

        try {
            Referral::query()->create([
                'link_id' => $link->id,
                'referrer_tenant_id' => $link->tenant_id,
                'referee_tenant_id' => $refereeTenantId,
                'status' => Referral::ATTRIBUTED,
                'attributed_by' => $userId,
            ]);
        } catch (UniqueConstraintViolationException) {
            return 'already_attributed';
        }

        $this->audit('billing.referral.attributed', $refereeTenantId, $userId, null, ['referrer_tenant_id' => $link->tenant_id]);

        return 'attributed';
    }

    public function qualify(int $refereeTenantId, bool $includeReview = false): ?Referral
    {
        if (! $this->enabled()) {
            return null;
        }

        $referral = Referral::query()
            ->where('referee_tenant_id', $refereeTenantId)
            ->whereIn('status', $includeReview ? [Referral::ATTRIBUTED, Referral::REVIEW] : [Referral::ATTRIBUTED])
            ->first();

        if (! $referral instanceof Referral) {
            return null;
        }

        $referrerTax = $this->taxNumber($referral->referrer_tenant_id);
        $refereeTax = $this->taxNumber($refereeTenantId);

        if ($referrerTax === null || $refereeTax === null) {
            return $this->transition($referral, Referral::REVIEW, 'tax_number_missing', 'billing.referral.review');
        }

        if ($referrerTax === $refereeTax) {
            return $this->transition($referral, Referral::REJECTED, 'same_tax_number', 'billing.referral.rejected');
        }

        return $this->transition($referral, Referral::QUALIFIED, null, 'billing.referral.qualified', [
            'qualified_at' => now(),
            'referrer_reward' => Referral::REWARD_PENDING,
            'referee_reward' => Referral::REWARD_PENDING,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function transition(Referral $referral, string $status, ?string $reason, string $action, array $attributes = []): ?Referral
    {
        if ($referral->status === $status) {
            return $referral;
        }

        $claimed = Referral::query()
            ->whereKey($referral->id)
            ->where('status', $referral->status)
            ->update([...$attributes, 'status' => $status, 'reject_reason' => $reason, 'updated_at' => now()]);

        if ($claimed !== 1) {
            return null;
        }

        $this->audit($action, $referral->referee_tenant_id, null, $reason, ['referrer_tenant_id' => $referral->referrer_tenant_id]);

        return $referral->refresh();
    }

    private function taxNumber(int $tenantId): ?string
    {
        $profile = $this->tenants->runAs($tenantId, fn () => $this->profiles->current());
        $tax = $profile?->taxNumber;
        $digits = $tax === null ? '' : preg_replace('/\D+/', '', $tax);
        $digits = $digits === null ? '' : substr($digits, 0, 8);

        return strlen($digits) === 8 ? $digits : null;
    }

    /**
     * @param  array<string, scalar|null>  $details
     */
    private function audit(string $action, int $tenantId, ?int $actorId, ?string $reason, array $details): void
    {
        $subscription = Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->first();

        $this->events->dispatch(new SubscriptionLifecycleEvent(
            action: $action,
            tenantId: $tenantId,
            subscriptionId: $subscription?->public_id,
            previousStatus: $subscription?->status->value,
            status: $subscription?->status->value,
            source: $actorId === null ? 'system' : 'user:'.$actorId,
            actorId: $actorId,
            reason: $reason,
            occurredAt: CarbonImmutable::now(),
            details: $details,
            subjectType: 'billing_referral',
            subjectId: (string) $tenantId,
        ));
    }
}

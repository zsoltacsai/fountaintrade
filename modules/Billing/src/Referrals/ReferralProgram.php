<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Referrals;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Models\Referral;
use FountainTrade\Billing\Models\ReferralLink;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

final readonly class ReferralProgram
{
    public const string FLAG = 'billing.referrals';

    public const int REWARD_MONTHS = 1;

    public const int MAX_REWARD_MONTHS_PER_REFERRER = 12;

    public const int REVIEW_WINDOW_DAYS = 90;

    public function __construct(
        private ManagesTenantContext $tenants,
        private TenantInvoiceProfileDirectory $profiles,
        private FeatureFlags $features,
        private Dispatcher $events,
        private ConnectionInterface $database,
    ) {}

    public function enabled(): bool
    {
        return $this->features->active(self::FLAG, FeatureContext::platform());
    }

    public function linkFor(int $tenantId): ?ReferralLink
    {
        if (! $this->enabled() || $this->billingMode($tenantId) === BillingMode::Comped) {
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

        if (! $link instanceof ReferralLink || $link->tenant_id === $refereeTenantId || $this->billingMode($link->tenant_id) === BillingMode::Comped) {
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

    public function qualify(int $refereeTenantId, bool $includeReview = false, ?CarbonImmutable $paidAt = null): ?Referral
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

        if ($referral->status === Referral::REVIEW && $this->reviewExpired($referral)) {
            return $this->transition($referral, Referral::REJECTED, 'review_expired', 'billing.referral.rejected');
        }

        $clock = $referral->first_paid_at === null ? ['first_paid_at' => ($paidAt ?? CarbonImmutable::now())->utc()] : [];

        $referrerTax = $this->taxNumber($referral->referrer_tenant_id);
        $refereeTax = $this->taxNumber($refereeTenantId);

        if ($referrerTax === null || $refereeTax === null) {
            return $this->transition($referral, Referral::REVIEW, 'tax_number_missing', 'billing.referral.review', $clock);
        }

        if ($referrerTax === $refereeTax) {
            return $this->transition($referral, Referral::REJECTED, 'same_tax_number', 'billing.referral.rejected', $clock);
        }

        if (! $this->isPaying($referral->referrer_tenant_id)) {
            return $this->transition($referral, Referral::REVIEW, 'referrer_not_paying', 'billing.referral.review', $clock);
        }

        return $this->database->transaction(function () use ($referral, $clock): ?Referral {
            ReferralLink::query()->where('tenant_id', $referral->referrer_tenant_id)->lockForUpdate()->first();

            $rewarded = Referral::query()
                ->where('referrer_tenant_id', $referral->referrer_tenant_id)
                ->whereIn('referrer_reward', [Referral::REWARD_PENDING, Referral::REWARD_CREDITED])
                ->count() * self::REWARD_MONTHS;

            return $this->transition($referral, Referral::QUALIFIED, null, 'billing.referral.qualified', [
                ...$clock,
                'qualified_at' => now(),
                'referrer_reward' => $rewarded + self::REWARD_MONTHS <= self::MAX_REWARD_MONTHS_PER_REFERRER ? Referral::REWARD_PENDING : Referral::REWARD_CAPPED,
                'referee_reward' => Referral::REWARD_PENDING,
            ]);
        });
    }

    public function creditReward(int $referralId, string $party, ?int $actorId, string $note): bool
    {
        if (! in_array($party, ['referrer', 'referee'], true)) {
            return false;
        }

        $column = $party.'_reward';
        $referral = Referral::query()->whereKey($referralId)->where('status', Referral::QUALIFIED)->first();

        if (! $referral instanceof Referral) {
            return false;
        }

        $claimed = Referral::query()->whereKey($referral->id)->where($column, Referral::REWARD_PENDING)->update([$column => Referral::REWARD_CREDITED, 'updated_at' => now()]);

        if ($claimed !== 1) {
            return false;
        }

        $tenantId = $party === 'referrer' ? $referral->referrer_tenant_id : $referral->referee_tenant_id;
        $this->audit('billing.referral.reward_credited', $tenantId, $actorId, $note, ['party' => $party, 'months' => self::REWARD_MONTHS]);

        return true;
    }

    public function reviewDeadline(Referral $referral): ?CarbonImmutable
    {
        return $referral->first_paid_at?->toImmutable()->utc()->addDays(self::REVIEW_WINDOW_DAYS);
    }

    private function reviewExpired(Referral $referral): bool
    {
        $deadline = $this->reviewDeadline($referral);

        return $deadline !== null && CarbonImmutable::now()->utc()->greaterThan($deadline);
    }

    private function billingMode(int $tenantId): ?BillingMode
    {
        return Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->first()?->billing_mode;
    }

    private function isPaying(int $tenantId): bool
    {
        return $this->billingMode($tenantId) === BillingMode::Paid;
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

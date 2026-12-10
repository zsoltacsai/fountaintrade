<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Lifecycle;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\SubscriptionChange;
use FountainTrade\Billing\Notifications\NoticeSender;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class LifecycleRunner
{
    private const int TRIAL_REMINDER_DAYS = 3;

    private const array COMPED_REMINDER_DAYS = [1, 7, 30];

    private const array GRACE_REMINDER_DAYS = [6, 3];

    public function __construct(
        private SubscriptionManager $subscriptions,
        private NoticeSender $notices,
        private ConfigRepository $config,
    ) {}

    /**
     * @return array{trials_expired: int, comps_expired: int, grace_expired: int, reminders: int}
     */
    public function run(CarbonImmutable $now): array
    {
        $result = ['trials_expired' => 0, 'comps_expired' => 0, 'grace_expired' => 0, 'reminders' => 0];

        foreach ($this->due(SubscriptionStatus::Trialing, 'trial_ends_at', $now) as $subscription) {
            $result['trials_expired'] += $this->attempt(fn () => $this->hasScheduledCancellation($subscription->tenant_id)
                ? $this->subscriptions->cancelAtPeriodEnd($subscription->tenant_id)
                : $this->subscriptions->expireTrial($subscription->tenant_id));
        }

        foreach (Subscription::withoutTenantScope()
            ->where('status', SubscriptionStatus::Active)
            ->where('billing_mode', BillingMode::Comped)
            ->whereNotNull('comped_until')
            ->where('comped_until', '<=', $now)
            ->get() as $subscription) {
            $result['comps_expired'] += $this->attempt(fn () => $this->subscriptions->expireComp($subscription->tenant_id));
        }

        foreach ($this->due(SubscriptionStatus::PastDue, 'grace_ends_at', $now) as $subscription) {
            $result['grace_expired'] += $this->attempt(fn () => $this->subscriptions->expireGrace($subscription->tenant_id));
        }

        $result['reminders'] = $this->trialReminders($now) + $this->compedReminders($now) + $this->graceReminders($now);

        return $result;
    }

    /**
     * @return iterable<Subscription>
     */
    private function due(SubscriptionStatus $status, string $column, CarbonImmutable $now): iterable
    {
        return Subscription::withoutTenantScope()
            ->where('status', $status)
            ->whereNotNull($column)
            ->where($column, '<=', $now)
            ->get();
    }

    private function hasScheduledCancellation(int $tenantId): bool
    {
        return SubscriptionChange::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->where('kind', SubscriptionChange::CANCEL)
            ->where('status', SubscriptionChange::SCHEDULED)
            ->exists();
    }

    private function attempt(callable $transition): int
    {
        try {
            $transition();
        } catch (InvalidSubscriptionTransition) {
            return 0;
        }

        return 1;
    }

    private function trialReminders(CarbonImmutable $now): int
    {
        $sent = 0;

        foreach (Subscription::withoutTenantScope()
            ->where('status', SubscriptionStatus::Trialing)
            ->where('trial_ends_at', '>', $now)
            ->where('trial_ends_at', '<=', $now->addDays(self::TRIAL_REMINDER_DAYS))
            ->get() as $subscription) {
            $endsAt = CarbonImmutable::instance($subscription->trial_ends_at);

            $sent += (int) $this->notices->sendOnce(
                $subscription->tenant_id,
                $subscription->id,
                'trial_ending:'.$endsAt->toDateString(),
                'trial_ending',
                ['date' => $endsAt->toDateString()],
            );
        }

        return $sent;
    }

    private function compedReminders(CarbonImmutable $now): int
    {
        $sent = 0;

        foreach (Subscription::withoutTenantScope()
            ->where('status', SubscriptionStatus::Active)
            ->where('billing_mode', BillingMode::Comped)
            ->where('comped_until', '>', $now)
            ->where('comped_until', '<=', $now->addDays(max(self::COMPED_REMINDER_DAYS)))
            ->get() as $subscription) {
            $endsAt = CarbonImmutable::instance($subscription->comped_until);
            $threshold = $this->smallestThreshold($now, $endsAt, self::COMPED_REMINDER_DAYS);

            if ($threshold === null) {
                continue;
            }

            $sent += (int) $this->notices->sendOnce(
                $subscription->tenant_id,
                $subscription->id,
                'comped_ending:'.$threshold.':'.$endsAt->toDateString(),
                'comped_ending',
                ['date' => $endsAt->toDateString(), 'days' => (string) $threshold],
            );
        }

        return $sent;
    }

    private function graceReminders(CarbonImmutable $now): int
    {
        $sent = 0;
        $graceDays = $this->graceDays();

        foreach (Subscription::withoutTenantScope()
            ->where('status', SubscriptionStatus::PastDue)
            ->where('grace_ends_at', '>', $now)
            ->get() as $subscription) {
            $endsAt = CarbonImmutable::instance($subscription->grace_ends_at);
            $elapsedDays = (int) floor($endsAt->subDays($graceDays)->diffInDays($now, false));

            foreach (self::GRACE_REMINDER_DAYS as $day) {
                if ($elapsedDays >= $day) {
                    $sent += (int) $this->notices->sendOnce(
                        $subscription->tenant_id,
                        $subscription->id,
                        'grace_day_'.$day.':'.$endsAt->toDateString(),
                        'grace_reminder',
                        ['date' => $endsAt->toDateString()],
                    );

                    break;
                }
            }
        }

        return $sent;
    }

    /**
     * @param  list<int>  $thresholds
     */
    private function smallestThreshold(CarbonImmutable $now, CarbonImmutable $endsAt, array $thresholds): ?int
    {
        foreach ($thresholds as $days) {
            if ($endsAt->lessThanOrEqualTo($now->addDays($days))) {
                return $days;
            }
        }

        return null;
    }

    private function graceDays(): int
    {
        $days = $this->config->get('billing.grace_days', 7);

        return is_int($days) && $days > 0 ? $days : 7;
    }
}

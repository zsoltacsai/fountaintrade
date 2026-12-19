<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Subscriptions;

use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\SubscriptionAdministration;
use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Contracts\SubscriptionTenantNotFound;
use FountainTrade\Billing\Events\SubscriptionCanceled;
use FountainTrade\Billing\Events\SubscriptionGranted;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\SubscriptionChange;
use FountainTrade\Billing\Models\SubscriptionEvent;
use FountainTrade\Billing\Payments\ProviderSubscriptionTerminator;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final readonly class SubscriptionManager implements SubscriptionAdministration
{
    public function __construct(
        private SubscriptionStateMachine $machine,
        private SubscriptionEntitlementSync $sync,
        private ManagesTenantContext $tenants,
        private TenantDirectory $directory,
        private PlanRepository $plans,
        private DatabaseManager $database,
        private Dispatcher $events,
        private AuditLog $audit,
        private AccessModeSync $access,
        private ConfigRepository $config,
        private ProviderSubscriptionTerminator $terminator,
    ) {}

    public function grantComped(
        int $tenantId,
        string $planSlug,
        ?CarbonImmutable $compedUntil,
        int $actorId,
        string $reason,
    ): SubscriptionData {
        return $this->grant($tenantId, $planSlug, $compedUntil, $actorId, $reason, 'admin:'.$actorId);
    }

    public function grantFromCoupon(
        int $tenantId,
        string $planSlug,
        ?CarbonImmutable $compedUntil,
        int $userId,
        int $couponId,
    ): SubscriptionData {
        return $this->grant($tenantId, $planSlug, $compedUntil, $userId, 'coupon_redeemed', 'coupon:'.$couponId, 'system:billing');
    }

    private function grant(
        int $tenantId,
        string $planSlug,
        ?CarbonImmutable $compedUntil,
        int $actorId,
        string $reason,
        string $source,
        ?string $actor = null,
    ): SubscriptionData {
        $this->assertTenantExists($tenantId);

        $plan = $this->plans->find($planSlug) ?? throw PlanNotFound::slug($planSlug);
        $now = CarbonImmutable::now();

        if ($compedUntil instanceof CarbonImmutable && $compedUntil->lessThanOrEqualTo($now)) {
            $exception = InvalidSubscriptionTransition::expiredComp($this->currentStatus($tenantId));

            $this->recordRejection($tenantId, $actorId, $exception);

            throw $exception;
        }

        $applied = $this->apply(
            $tenantId,
            SubscriptionTransition::Grant,
            $actorId,
            $reason,
            $now,
            $source,
            static function (Subscription $subscription) use ($plan, $compedUntil): void {
                $subscription->fill([
                    'billing_mode' => BillingMode::Comped,
                    'plan_slug' => $plan->slug,
                    'addons' => null,
                    'comped_until' => $compedUntil,
                    'canceled_at' => null,
                    'trial_ends_at' => null,
                    'grace_ends_at' => null,
                    'read_only_since' => null,
                ]);
            },
            null,
            fn () => $this->terminateProviderBilling($tenantId, SubscriptionTransition::Grant),
        );

        $this->events->dispatch(new SubscriptionGranted(
            tenantId: $tenantId,
            subscriptionId: $applied->data->publicId,
            planSlug: $applied->data->planSlug,
            previousPlanSlug: $applied->previousPlanSlug,
            previousStatus: $applied->previousStatus?->value,
            compedUntil: $applied->data->compedUntil,
            actorId: $actorId,
            reason: $reason,
            occurredAt: $now,
        ));

        $this->sync->sync($applied->data, $applied->subscriptionId, SubscriptionTransition::Grant, $actor ?? $source);
        $this->access->apply($applied->data, $source, $actorId);

        return $applied->data;
    }

    public function cancel(int $tenantId, int $actorId, string $reason): SubscriptionData
    {
        $this->assertTenantExists($tenantId);

        $now = CarbonImmutable::now();

        $applied = $this->apply(
            $tenantId,
            SubscriptionTransition::Cancel,
            $actorId,
            $reason,
            $now,
            'admin:'.$actorId,
            static function (Subscription $subscription) use ($now): void {
                $subscription->canceled_at = Carbon::instance($now);
                $subscription->grace_ends_at = null;
                $subscription->read_only_since = Carbon::instance($now);
            },
            null,
            fn () => $this->terminateProviderBilling($tenantId, SubscriptionTransition::Cancel),
        );

        $this->events->dispatch(new SubscriptionCanceled(
            tenantId: $tenantId,
            subscriptionId: $applied->data->publicId,
            planSlug: $applied->data->planSlug,
            previousStatus: $applied->previousStatus instanceof SubscriptionStatus ? $applied->previousStatus->value : 'none',
            actorId: $actorId,
            reason: $reason,
            occurredAt: $now,
        ));

        $this->sync->sync($applied->data, $applied->subscriptionId, SubscriptionTransition::Cancel, 'admin:'.$actorId);
        $this->access->apply($applied->data, 'admin:'.$actorId, $actorId);

        return $applied->data;
    }

    public function startTrial(int $tenantId, string $planSlug, CarbonImmutable $endsAt, string $source, ?int $actorId = null): SubscriptionData
    {
        $this->assertTenantExists($tenantId);

        $plan = $this->plans->find($planSlug) ?? throw PlanNotFound::slug($planSlug);

        return $this->lifecycle(
            $tenantId,
            SubscriptionTransition::StartTrial,
            'billing.trial.started',
            $actorId,
            'trial_started',
            $source,
            static function (Subscription $subscription) use ($plan, $endsAt): void {
                $subscription->fill([
                    'billing_mode' => BillingMode::Trial,
                    'plan_slug' => $plan->slug,
                    'addons' => null,
                    'comped_until' => null,
                    'canceled_at' => null,
                    'trial_ends_at' => $endsAt,
                    'grace_ends_at' => null,
                    'read_only_since' => null,
                ]);
            },
            null,
            ['trial_ends_at' => $endsAt->toIso8601String()],
        );
    }

    public function expireTrial(int $tenantId, string $source = 'system:scheduler'): SubscriptionData
    {
        return $this->suspendWith($tenantId, SubscriptionTransition::ExpireTrial, 'billing.trial.expired', null, 'trial_expired', $source, BillingMode::Trial);
    }

    public function expireComp(int $tenantId, string $source = 'system:scheduler'): SubscriptionData
    {
        return $this->suspendWith($tenantId, SubscriptionTransition::ExpireComp, 'billing.comped.expired', null, 'comped_expired', $source, BillingMode::Comped);
    }

    public function expireGrace(int $tenantId, string $source = 'system:scheduler'): SubscriptionData
    {
        return $this->suspendWith($tenantId, SubscriptionTransition::ExpireGrace, 'billing.grace.expired', null, 'grace_expired', $source, BillingMode::Paid);
    }

    public function suspend(int $tenantId, int $actorId, string $reason): SubscriptionData
    {
        return $this->suspendWith($tenantId, SubscriptionTransition::Suspend, 'billing.subscription.suspended', $actorId, $reason, 'admin:'.$actorId, null);
    }

    public function reactivate(int $tenantId, int $actorId, string $reason): SubscriptionData
    {
        return $this->recover($tenantId, SubscriptionTransition::Reactivate, 'billing.subscription.reactivated', $actorId, $reason, 'admin:'.$actorId);
    }

    public function failPayment(int $tenantId, string $source, string $reason = 'payment_failed'): SubscriptionData
    {
        $this->assertTenantExists($tenantId);

        $now = CarbonImmutable::now();
        $graceEndsAt = $now->addDays($this->graceDays());

        return $this->lifecycle(
            $tenantId,
            SubscriptionTransition::FailPayment,
            'billing.payment.failed',
            null,
            $reason,
            $source,
            static function (Subscription $subscription) use ($graceEndsAt): void {
                $subscription->grace_ends_at = Carbon::instance($graceEndsAt);
            },
            static function (Subscription $subscription): void {
                if ($subscription->billing_mode !== BillingMode::Paid) {
                    throw InvalidSubscriptionTransition::wrongMode($subscription->status, SubscriptionTransition::FailPayment->value, $subscription->billing_mode);
                }
            },
            ['grace_ends_at' => $graceEndsAt->toIso8601String()],
        );
    }

    public function recoverPayment(int $tenantId, string $source): SubscriptionData
    {
        return $this->recover($tenantId, SubscriptionTransition::RecoverPayment, 'billing.payment.recovered', null, 'payment_succeeded', $source, BillingMode::Paid);
    }

    /**
     * @param  list<string>  $addons
     */
    public function activatePaid(int $tenantId, string $planSlug, string $source, array $addons = []): SubscriptionData
    {
        $this->assertTenantExists($tenantId);

        $plan = $this->plans->find($planSlug) ?? throw PlanNotFound::slug($planSlug);

        return $this->lifecycle(
            $tenantId,
            SubscriptionTransition::Activate,
            'billing.subscription.activated',
            null,
            'payment_confirmed',
            $source,
            static function (Subscription $subscription) use ($plan, $addons): void {
                $subscription->fill([
                    'billing_mode' => BillingMode::Paid,
                    'plan_slug' => $plan->slug,
                    'addons' => $addons === [] ? null : array_values(array_unique($addons)),
                    'comped_until' => null,
                    'canceled_at' => null,
                    'trial_ends_at' => null,
                    'grace_ends_at' => null,
                    'read_only_since' => null,
                ]);
            },
            static function (Subscription $subscription): void {
                if ($subscription->status === SubscriptionStatus::Active && $subscription->billing_mode === BillingMode::Paid) {
                    throw InvalidSubscriptionTransition::wrongMode($subscription->status, SubscriptionTransition::Activate->value, $subscription->billing_mode);
                }
            },
        );
    }

    public function cancelFromProvider(int $tenantId, string $source): SubscriptionData
    {
        return $this->cancelBySystem($tenantId, 'billing.payment.provider_canceled', 'provider_canceled', $source, true);
    }

    public function cancelAtPeriodEnd(int $tenantId, string $source = 'system:scheduler'): SubscriptionData
    {
        return $this->cancelBySystem($tenantId, 'billing.cancellation.applied', 'cancel_at_period_end', $source);
    }

    public function changePlan(int $tenantId, string $planSlug, string $source, ?int $actorId = null): SubscriptionData
    {
        $this->assertTenantExists($tenantId);

        $plan = $this->plans->find($planSlug) ?? throw PlanNotFound::slug($planSlug);

        return $this->lifecycle(
            $tenantId,
            SubscriptionTransition::ChangePlan,
            'billing.subscription.plan_changed',
            $actorId,
            'plan_changed',
            $source,
            static function (Subscription $subscription) use ($plan): void {
                $subscription->plan_slug = $plan->slug;
            },
            static function (Subscription $subscription): void {
                if ($subscription->billing_mode !== BillingMode::Paid) {
                    throw InvalidSubscriptionTransition::wrongMode($subscription->status, SubscriptionTransition::ChangePlan->value, $subscription->billing_mode);
                }
            },
            ['plan' => $plan->slug],
        );
    }

    private function cancelBySystem(int $tenantId, string $action, string $reason, string $source, bool $requirePaid = false): SubscriptionData
    {
        $this->assertTenantExists($tenantId);

        $now = CarbonImmutable::now();

        return $this->lifecycle(
            $tenantId,
            SubscriptionTransition::Cancel,
            $action,
            null,
            $reason,
            $source,
            static function (Subscription $subscription) use ($now): void {
                $subscription->canceled_at = Carbon::instance($now);
                $subscription->grace_ends_at = null;
                $subscription->read_only_since = Carbon::instance($now);
            },
            $requirePaid ? static function (Subscription $subscription): void {
                if ($subscription->billing_mode !== BillingMode::Paid) {
                    throw InvalidSubscriptionTransition::wrongMode($subscription->status, SubscriptionTransition::Cancel->value, $subscription->billing_mode);
                }
            } : null,
        );
    }

    private function suspendWith(
        int $tenantId,
        SubscriptionTransition $transition,
        string $action,
        ?int $actorId,
        string $reason,
        string $source,
        ?BillingMode $requiredMode,
    ): SubscriptionData {
        $this->assertTenantExists($tenantId);

        $now = CarbonImmutable::now();

        return $this->lifecycle(
            $tenantId,
            $transition,
            $action,
            $actorId,
            $reason,
            $source,
            static function (Subscription $subscription) use ($now): void {
                $subscription->grace_ends_at = null;
                $subscription->read_only_since = Carbon::instance($now);
            },
            $this->modeGuard($transition, $requiredMode),
        );
    }

    private function recover(
        int $tenantId,
        SubscriptionTransition $transition,
        string $action,
        ?int $actorId,
        string $reason,
        string $source,
        ?BillingMode $requiredMode = null,
    ): SubscriptionData {
        $this->assertTenantExists($tenantId);

        $now = CarbonImmutable::now();
        $modeGuard = $this->modeGuard($transition, $requiredMode);

        return $this->lifecycle(
            $tenantId,
            $transition,
            $action,
            $actorId,
            $reason,
            $source,
            static function (Subscription $subscription): void {
                $subscription->grace_ends_at = null;
                $subscription->read_only_since = null;
            },
            static function (Subscription $subscription) use ($transition, $now, $modeGuard): void {
                $modeGuard($subscription);

                if ($transition === SubscriptionTransition::Reactivate) {
                    if ($subscription->billing_mode === BillingMode::Trial) {
                        throw InvalidSubscriptionTransition::wrongMode($subscription->status, $transition->value, $subscription->billing_mode);
                    }

                    if ($subscription->billing_mode === BillingMode::Comped
                        && $subscription->comped_until !== null
                        && $subscription->comped_until->lessThanOrEqualTo($now)) {
                        throw InvalidSubscriptionTransition::expiredComp($subscription->status);
                    }
                }
            },
        );
    }

    /**
     * @return Closure(Subscription): void
     */
    private function modeGuard(SubscriptionTransition $transition, ?BillingMode $requiredMode): Closure
    {
        return static function (Subscription $subscription) use ($transition, $requiredMode): void {
            if ($requiredMode instanceof BillingMode && $subscription->billing_mode !== $requiredMode) {
                throw InvalidSubscriptionTransition::wrongMode($subscription->status, $transition->value, $subscription->billing_mode);
            }
        };
    }

    /**
     * @param  Closure(Subscription): void  $mutate
     * @param  (Closure(Subscription): void)|null  $guard
     * @param  array<string, scalar|null>  $details
     */
    private function lifecycle(
        int $tenantId,
        SubscriptionTransition $transition,
        string $action,
        ?int $actorId,
        string $reason,
        string $source,
        Closure $mutate,
        ?Closure $guard = null,
        array $details = [],
    ): SubscriptionData {
        $now = CarbonImmutable::now();

        $applied = $this->apply($tenantId, $transition, $actorId, $reason, $now, $source, $mutate, $guard);

        $this->events->dispatch(new SubscriptionLifecycleEvent(
            action: $action,
            tenantId: $tenantId,
            subscriptionId: $applied->data->publicId,
            previousStatus: $applied->previousStatus?->value,
            status: $applied->data->status->value,
            source: $source,
            actorId: $actorId,
            reason: $reason,
            occurredAt: $now,
            details: $details,
        ));

        $this->sync->sync($applied->data, $applied->subscriptionId, $transition, $source);
        $this->access->apply($applied->data, $source, $actorId);

        return $applied->data;
    }

    private function lockWaitSeconds(): int
    {
        $seconds = $this->config->get('billing.lock_wait_seconds', 5);

        return is_int($seconds) && $seconds > 0 ? $seconds : 5;
    }

    private function graceDays(): int
    {
        $days = $this->config->get('billing.grace_days', 7);

        return is_int($days) && $days > 0 ? $days : 7;
    }

    /**
     * @param  Closure(Subscription): void  $mutate
     * @param  (Closure(Subscription): void)|null  $guard
     */
    private function apply(
        int $tenantId,
        SubscriptionTransition $transition,
        ?int $actorId,
        string $reason,
        CarbonImmutable $now,
        string $source,
        Closure $mutate,
        ?Closure $guard = null,
        ?Closure $beforeTransaction = null,
    ): AppliedTransition {
        try {
            return Cache::lock('billing:subscription:'.$tenantId, $beforeTransaction instanceof Closure ? 120 : 30)->block($this->lockWaitSeconds(), function () use ($tenantId, $transition, $reason, $now, $source, $mutate, $guard, $beforeTransaction): AppliedTransition {
                if ($beforeTransaction instanceof Closure) {
                    $beforeTransaction();
                }

                return $this->tenants->runAs($tenantId, fn (): AppliedTransition => $this->database->transaction(
                    function () use ($transition, $reason, $now, $source, $mutate, $guard): AppliedTransition {
                        $existing = Subscription::query()->lockForUpdate()->first();
                        $from = $existing?->status;
                        $to = $this->machine->next($from, $transition);

                        if ($existing instanceof Subscription && $guard instanceof Closure) {
                            $guard($existing);
                        }

                        $previousPlan = $existing?->plan_slug;

                        $subscription = $existing ?? new Subscription([
                            'public_id' => strtolower((string) Str::ulid()),
                        ]);
                        $subscription->status = $to;
                        $mutate($subscription);
                        $subscription->save();

                        if ($transition === SubscriptionTransition::Cancel) {
                            SubscriptionChange::query()->where('status', SubscriptionChange::SCHEDULED)->update([
                                'status' => SubscriptionChange::APPLIED,
                                'scheduled_tenant_id' => null,
                            ]);
                        }

                        if ($transition === SubscriptionTransition::Activate) {
                            SubscriptionChange::query()->where('status', SubscriptionChange::SCHEDULED)->update([
                                'status' => SubscriptionChange::WITHDRAWN,
                                'scheduled_tenant_id' => null,
                            ]);
                        }

                        SubscriptionEvent::query()->create([
                            'subscription_id' => $subscription->id,
                            'event' => 'subscription_'.$transition->value,
                            'from_status' => $from,
                            'to_status' => $to,
                            'billing_mode' => $subscription->billing_mode,
                            'plan_slug' => $subscription->plan_slug,
                            'source' => $source,
                            'note' => $reason,
                            'occurred_at' => $now,
                        ]);

                        return new AppliedTransition($subscription->toData(), $subscription->id, $from, $previousPlan);
                    },
                ));
            });
        } catch (InvalidSubscriptionTransition $exception) {
            $this->recordRejection($tenantId, $actorId, $exception);

            throw $exception;
        }
    }

    private function recordRejection(int $tenantId, ?int $actorId, InvalidSubscriptionTransition $exception): void
    {
        $this->audit->record(new AuditEntry(
            action: 'billing.subscription.transition_rejected',
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: 'billing_subscription',
            context: [
                'tenant_id' => $tenantId,
                'transition' => $exception->transition,
                'from_status' => $exception->fromStatus?->value,
                'actor_id' => $actorId,
            ],
        ));
    }

    private function terminateProviderBilling(int $tenantId, SubscriptionTransition $transition): void
    {
        if ($this->machine->allows($this->currentStatus($tenantId), $transition)) {
            $this->terminator->terminate($tenantId);
        }
    }

    private function currentStatus(int $tenantId): ?SubscriptionStatus
    {
        return $this->tenants->runAs($tenantId, static fn (): ?SubscriptionStatus => Subscription::query()->first()?->status);
    }

    private function assertTenantExists(int $tenantId): void
    {
        if (! $this->directory->find($tenantId)) {
            throw SubscriptionTenantNotFound::id($tenantId);
        }
    }
}

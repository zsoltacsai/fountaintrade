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
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\SubscriptionEvent;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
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
        return $this->grant($tenantId, $planSlug, $compedUntil, $userId, 'Coupon redeemed', 'coupon:'.$couponId, 'user:'.$userId);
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
                    'comped_until' => $compedUntil,
                    'canceled_at' => null,
                ]);
            },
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
            },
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

        return $applied->data;
    }

    /**
     * @param  Closure(Subscription): void  $mutate
     */
    private function apply(
        int $tenantId,
        SubscriptionTransition $transition,
        int $actorId,
        string $reason,
        CarbonImmutable $now,
        string $source,
        Closure $mutate,
    ): AppliedTransition {
        try {
            return $this->tenants->runAs($tenantId, fn (): AppliedTransition => $this->database->transaction(
                function () use ($transition, $reason, $now, $source, $mutate): AppliedTransition {
                    $existing = Subscription::query()->lockForUpdate()->first();
                    $from = $existing?->status;
                    $to = $this->machine->next($from, $transition);
                    $previousPlan = $existing?->plan_slug;

                    $subscription = $existing ?? new Subscription([
                        'public_id' => strtolower((string) Str::ulid()),
                    ]);
                    $subscription->status = $to;
                    $mutate($subscription);
                    $subscription->save();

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
        } catch (InvalidSubscriptionTransition $exception) {
            $this->recordRejection($tenantId, $actorId, $exception);

            throw $exception;
        }
    }

    private function recordRejection(int $tenantId, int $actorId, InvalidSubscriptionTransition $exception): void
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

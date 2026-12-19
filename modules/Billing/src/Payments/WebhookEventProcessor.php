<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\ProviderCancellationFailed;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Guarantee\PriceLockManager;
use FountainTrade\Billing\Invoices\PlatformInvoiceRecorder;
use FountainTrade\Billing\Models\CheckoutSession;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Referrals\ReferralProgram;
use FountainTrade\Billing\Subscriptions\SubscriptionChanges;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Carbon;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class WebhookEventProcessor
{
    public function __construct(
        private PaymentProviderRegistry $providers,
        private SubscriptionManager $manager,
        private SubscriptionChanges $changes,
        private PlatformInvoiceRecorder $invoices,
        private ManagesTenantContext $tenants,
        private Dispatcher $events,
        private ProviderSubscriptionTerminator $terminator,
        private LoggerInterface $logger,
        private PriceLockManager $locks,
        private ReferralProgram $referrals,
    ) {}

    public function process(int $webhookEventId): void
    {
        $event = WebhookEvent::query()->find($webhookEventId);

        if (! $event instanceof WebhookEvent || in_array($event->status, [WebhookEvent::PROCESSED, WebhookEvent::IGNORED], true)) {
            return;
        }

        WebhookEvent::query()->whereKey($event->id)->increment('attempts');
        $event->refresh();

        $type = ProviderEventType::fromProvider($event->event_type);

        if ($event->subscription_ref === null || in_array($type, [ProviderEventType::Unknown, ProviderEventType::RefundCreated], true)) {
            $this->finish($event, WebhookEvent::IGNORED, 'not_applicable');

            return;
        }

        $provider = $this->providers->get($event->provider) ?? throw WebhookProcessingFailed::because('provider_unavailable');
        $state = $provider->retrieveSubscription($event->subscription_ref) ?? throw WebhookProcessingFailed::because('provider_state_unavailable');

        if ($state->livemode !== $provider->mode()->isLive()) {
            $this->finish($event, WebhookEvent::IGNORED, 'livemode_mismatch');

            return;
        }

        $firstPayment = ! ProviderSubscription::withoutTenantScope()
            ->where('provider', $event->provider)
            ->where('provider_subscription_ref', $state->ref)
            ->exists();

        try {
            $result = $this->apply($event, $type, $state);
        } catch (PlanNotFound) {
            throw WebhookProcessingFailed::because('plan_not_found');
        } catch (InvalidSubscriptionTransition) {
            $result = 'transition_skipped';
        }

        if ($type === ProviderEventType::InvoicePaid) {
            $this->recordInvoices($provider, $state, $event, $result);
        }

        if ($firstPayment && $result === 'applied' && $state->livemode && $state->status === ProviderSubscriptionStatus::Active && in_array($type, [ProviderEventType::CheckoutCompleted, ProviderEventType::InvoicePaid], true)) {
            $this->recordPayingCustomer($provider, $state);
        }

        $status = match (true) {
            in_array($result, ['not_linked', 'session_mismatch'], true) => WebhookEvent::IGNORED,
            in_array($result, ['plan_mismatch', 'addons_mismatch', 'amount_mismatch', DuplicateSubscriptionAlerts::CODE], true) => WebhookEvent::FAILED,
            default => WebhookEvent::PROCESSED,
        };

        $this->finish($event, $status, $result === 'applied' ? null : $result);
    }

    private function recordPayingCustomer(PaymentProvider $provider, ProviderSubscriptionState $state): void
    {
        $subscription = $this->billedSubscription($provider, $state);

        if (! $subscription instanceof Subscription || $subscription->billing_mode !== BillingMode::Paid) {
            return;
        }

        $paidAt = $this->firstLivePaymentAt($provider, $state);

        if ($paidAt === null) {
            return;
        }

        $this->followUp($subscription->tenant_id, fn () => $this->locks->grantEarlyCustomer($subscription, $state));
        $this->followUp($subscription->tenant_id, fn () => $this->referrals->qualify($subscription->tenant_id, false, $paidAt));
    }

    private function firstLivePaymentAt(PaymentProvider $provider, ProviderSubscriptionState $state): ?CarbonImmutable
    {
        try {
            $invoices = $provider->paidInvoices($state->ref);
        } catch (Throwable $exception) {
            $this->logger->error('billing.paying_customer.payment_unconfirmed', ['provider_subscription' => $state->ref, 'error' => $exception::class]);

            return null;
        }

        $first = null;

        foreach ($invoices as $invoice) {
            if ($invoice->livemode !== $state->livemode || $invoice->grossMinor <= 0) {
                continue;
            }

            $paidAt = $invoice->paidAt ?? CarbonImmutable::now();

            if ($first === null || $paidAt->lessThan($first)) {
                $first = $paidAt;
            }
        }

        return $first;
    }

    private function followUp(int $tenantId, callable $step): void
    {
        try {
            $step();
        } catch (Throwable $exception) {
            $this->logger->error('billing.paying_customer.follow_up_failed', ['tenant' => $tenantId, 'error' => $exception::class]);
        }
    }

    private function recordInvoices(PaymentProvider $provider, ProviderSubscriptionState $state, WebhookEvent $event, string $result): void
    {
        $subscription = $result === 'session_mismatch' ? null : $this->billedSubscription($provider, $state);

        if ($subscription instanceof Subscription) {
            $this->invoices->recordPaid($subscription, $provider, $state, in_array($result, ['plan_mismatch', 'addons_mismatch', 'amount_mismatch'], true) ? $result : null);

            return;
        }

        $this->logger->error('billing.invoice.unrecorded', [
            'webhook_event' => $event->id,
            'provider' => $provider->name(),
            'provider_subscription' => $state->ref,
            'result' => $result,
        ]);
    }

    private function billedSubscription(PaymentProvider $provider, ProviderSubscriptionState $state): ?Subscription
    {
        $link = ProviderSubscription::withoutTenantScope()
            ->where('provider', $provider->name())
            ->where('provider_subscription_ref', $state->ref)
            ->first();

        if ($link instanceof ProviderSubscription) {
            return Subscription::withoutTenantScope()->find($link->subscription_id);
        }

        if ($state->clientReference === '') {
            return null;
        }

        $session = CheckoutSession::withoutTenantScope()->where('public_id', $state->clientReference)->first();

        return $session instanceof CheckoutSession
            ? Subscription::withoutTenantScope()->where('tenant_id', $session->tenant_id)->first()
            : Subscription::withoutTenantScope()->where('public_id', $state->clientReference)->first();
    }

    private function apply(WebhookEvent $event, ProviderEventType $type, ProviderSubscriptionState $state): string
    {
        $link = ProviderSubscription::withoutTenantScope()
            ->where('provider', $event->provider)
            ->where('provider_subscription_ref', $state->ref)
            ->first();

        $source = 'provider:'.$event->provider;

        if ($link instanceof ProviderSubscription) {
            $subscription = Subscription::withoutTenantScope()->find($link->subscription_id)
                ?? throw WebhookProcessingFailed::because('subscription_not_found');

            return $this->applyLinked($subscription, $link, $event, $state, $source);
        }

        $session = CheckoutSession::withoutTenantScope()->where('public_id', $state->clientReference)->first();
        $subscription = $session instanceof CheckoutSession
            ? Subscription::withoutTenantScope()->where('tenant_id', $session->tenant_id)->first()
            : Subscription::withoutTenantScope()->where('public_id', $state->clientReference)->first();
        $tenantId = $session instanceof CheckoutSession ? $session->tenant_id : $subscription?->tenant_id;

        if ($session instanceof CheckoutSession && ($session->provider !== $event->provider || $session->livemode !== $state->livemode)) {
            return 'session_mismatch';
        }

        if ($tenantId === null) {
            throw WebhookProcessingFailed::because('subscription_not_found');
        }

        $activates = in_array($type, [ProviderEventType::CheckoutCompleted, ProviderEventType::InvoicePaid], true)
            && $state->status === ProviderSubscriptionStatus::Active;

        if (! $activates) {
            return 'not_linked';
        }

        if ($session instanceof CheckoutSession) {
            $mismatch = $this->mismatch($session, $state);

            if ($mismatch !== null) {
                $this->flagMismatch($session, $state, $event, $mismatch);

                return $mismatch;
            }
        }

        $isPaidActive = $subscription instanceof Subscription
            && $subscription->status === SubscriptionStatus::Active
            && $subscription->billing_mode === BillingMode::Paid;

        $competing = $subscription instanceof Subscription ? $this->competingLink($subscription, $event->provider, $state) : null;

        if ($competing instanceof ProviderSubscription) {
            if ($isPaidActive) {
                $this->flagDuplicate($tenantId, $subscription, $competing, $event, $state);

                return DuplicateSubscriptionAlerts::CODE;
            }

            $this->retire($competing, $tenantId);
        }

        if (! $isPaidActive) {
            $this->activate($tenantId, $subscription, $state->planSlug, $source, $session instanceof CheckoutSession ? $this->normalizedAddons($session->addons ?? []) : []);
        }

        $subscription = Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->firstOrFail();

        $this->link($subscription, $event->provider, $state);
        $this->completeSession($session);

        return 'applied';
    }

    private function mismatch(CheckoutSession $session, ProviderSubscriptionState $state): ?string
    {
        if ($state->planSlug !== $session->plan_slug) {
            return 'plan_mismatch';
        }

        if ($state->addons !== $this->normalizedAddons($session->addons ?? [])) {
            return 'addons_mismatch';
        }

        if ($state->amountMinor !== $session->amount_minor
            || $state->currency === null
            || strtoupper($state->currency) !== strtoupper($session->currency)) {
            return 'amount_mismatch';
        }

        return null;
    }

    private function flagMismatch(CheckoutSession $session, ProviderSubscriptionState $state, WebhookEvent $event, string $code): void
    {
        $this->events->dispatch(new SubscriptionLifecycleEvent(
            action: 'billing.payment.mismatch',
            tenantId: $session->tenant_id,
            subscriptionId: null,
            previousStatus: null,
            status: null,
            source: 'provider:'.$event->provider,
            actorId: null,
            reason: $code,
            occurredAt: CarbonImmutable::now(),
            details: [
                'checkout_id' => $session->public_id,
                'event_id' => $event->provider_event_id,
                'expected_plan' => $session->plan_slug,
                'provider_plan' => $state->planSlug,
                'expected_addons' => implode(',', $this->normalizedAddons($session->addons ?? [])),
                'provider_addons' => implode(',', $state->addons),
                'expected_amount_minor' => $session->amount_minor,
                'provider_amount_minor' => $state->amountMinor,
                'expected_currency' => $session->currency,
                'provider_currency' => $state->currency,
            ],
            subjectType: 'billing_checkout',
            subjectId: $session->public_id,
        ));
    }

    /**
     * @param  list<string>  $addons
     * @return list<string>
     */
    private function normalizedAddons(array $addons): array
    {
        $normalized = array_values(array_unique(array_filter($addons, is_string(...))));
        sort($normalized);

        return $normalized;
    }

    /**
     * @param  list<string>  $addons
     */
    private function activate(int $tenantId, ?Subscription $subscription, string $planSlug, string $source, array $addons): void
    {
        if ($subscription instanceof Subscription
            && $subscription->billing_mode === BillingMode::Paid
            && $subscription->status === SubscriptionStatus::PastDue) {
            $this->manager->recoverPayment($tenantId, $source);

            return;
        }

        try {
            $this->manager->activatePaid($tenantId, $planSlug, $source, $addons);
        } catch (InvalidSubscriptionTransition $exception) {
            $current = Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->first();

            if (! ($current instanceof Subscription && $current->status === SubscriptionStatus::Active && $current->billing_mode === BillingMode::Paid)) {
                throw $exception;
            }
        }
    }

    private function applyLinked(Subscription $subscription, ProviderSubscription $link, WebhookEvent $event, ProviderSubscriptionState $state, string $source): string
    {
        $this->link($subscription, $event->provider, $state);

        $paid = $subscription->billing_mode === BillingMode::Paid;

        if ($this->isOrphaned($subscription, $state)) {
            $this->cancelOrphan($subscription, $event, $state);

            return 'orphan_canceled';
        }

        match ($state->status) {
            ProviderSubscriptionStatus::Active => $paid && in_array($subscription->status, [SubscriptionStatus::PastDue, SubscriptionStatus::Suspended], true)
                ? $this->manager->recoverPayment($subscription->tenant_id, $source)
                : null,
            ProviderSubscriptionStatus::PastDue => $paid && $subscription->status === SubscriptionStatus::Active
                ? $this->manager->failPayment($subscription->tenant_id, $source)
                : null,
            ProviderSubscriptionStatus::Canceled => $paid && $subscription->status !== SubscriptionStatus::Canceled
                ? $this->manager->cancelFromProvider($subscription->tenant_id, $source)
                : null,
            ProviderSubscriptionStatus::Paused => null,
        };

        $subscription = Subscription::withoutTenantScope()->whereKey($subscription->id)->firstOrFail();

        if ($paid && $subscription->status === SubscriptionStatus::Active && $state->status === ProviderSubscriptionStatus::Active) {
            if ($state->planSlug !== $subscription->plan_slug) {
                $this->manager->changePlan($subscription->tenant_id, $state->planSlug, $source);
            }

            $this->changes->syncFromProvider($subscription, $state);
        }

        return 'applied';
    }

    private function competingLink(Subscription $subscription, string $provider, ProviderSubscriptionState $state): ?ProviderSubscription
    {
        return ProviderSubscription::withoutTenantScope()
            ->where('subscription_id', $subscription->id)
            ->where('provider', $provider)
            ->where('provider_subscription_ref', '!=', $state->ref)
            ->where('provider_status', '!=', ProviderSubscriptionStatus::Canceled->value)
            ->first();
    }

    private function retire(ProviderSubscription $link, int $tenantId): void
    {
        try {
            $this->terminator->terminate($tenantId);
        } catch (ProviderCancellationFailed) {
            throw WebhookProcessingFailed::because('previous_subscription_cancel_failed');
        }

        $link->refresh();
    }

    private function flagDuplicate(int $tenantId, ?Subscription $subscription, ProviderSubscription $existing, WebhookEvent $event, ProviderSubscriptionState $state): void
    {
        $this->logger->error('billing.payment.duplicate_subscription', ['tenant' => $tenantId, 'event' => $event->provider_event_id]);

        $this->events->dispatch(new SubscriptionLifecycleEvent(
            action: 'billing.payment.duplicate_subscription',
            tenantId: $tenantId,
            subscriptionId: $subscription?->public_id,
            previousStatus: $subscription?->status->value,
            status: $subscription?->status->value,
            source: 'provider:'.$event->provider,
            actorId: null,
            reason: 'second_provider_subscription_for_a_paid_tenant',
            occurredAt: CarbonImmutable::now(),
            details: [
                'event_id' => $event->provider_event_id,
                'linked_ref' => $existing->provider_subscription_ref,
                'duplicate_ref' => $state->ref,
            ],
        ));
    }

    private function isOrphaned(Subscription $subscription, ProviderSubscriptionState $state): bool
    {
        if (! in_array($state->status, [ProviderSubscriptionStatus::Active, ProviderSubscriptionStatus::PastDue], true)) {
            return false;
        }

        return $subscription->billing_mode !== BillingMode::Paid || $subscription->status === SubscriptionStatus::Canceled;
    }

    private function cancelOrphan(Subscription $subscription, WebhookEvent $event, ProviderSubscriptionState $state): void
    {
        try {
            $this->terminator->terminate($subscription->tenant_id);
        } catch (ProviderCancellationFailed) {
            throw WebhookProcessingFailed::because('orphan_cancel_failed');
        }

        $this->events->dispatch(new SubscriptionLifecycleEvent(
            action: 'billing.payment.orphan_canceled',
            tenantId: $subscription->tenant_id,
            subscriptionId: $subscription->public_id,
            previousStatus: $subscription->status->value,
            status: $subscription->status->value,
            source: 'provider:'.$event->provider,
            actorId: null,
            reason: 'provider_billing_without_local_paid_subscription',
            occurredAt: CarbonImmutable::now(),
            details: ['event_id' => $event->provider_event_id, 'provider_ref' => $state->ref],
        ));
    }

    private function completeSession(?CheckoutSession $session): void
    {
        if (! $session instanceof CheckoutSession || $session->status === CheckoutSession::COMPLETED) {
            return;
        }

        $this->tenants->runAs($session->tenant_id, static function () use ($session): void {
            $session->close(CheckoutSession::COMPLETED);
        });
    }

    private function link(Subscription $subscription, string $provider, ProviderSubscriptionState $state): void
    {
        $this->tenants->runAs($subscription->tenant_id, static function () use ($subscription, $provider, $state): void {
            ProviderSubscription::query()->updateOrCreate(
                ['subscription_id' => $subscription->id],
                [
                    'provider' => $provider,
                    'provider_subscription_ref' => $state->ref,
                    'livemode' => $state->livemode,
                    'provider_status' => $state->status->value,
                    'current_period_end' => $state->currentPeriodEnd === null ? null : Carbon::instance($state->currentPeriodEnd),
                ],
            );
        });
    }

    private function finish(WebhookEvent $event, string $status, ?string $code): void
    {
        $event->forceFill([
            'status' => $status,
            'error_code' => $code,
            'processed_at' => now(),
        ])->save();
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use FountainTrade\Billing\Contracts\BillingMode;
use FountainTrade\Billing\Contracts\InvalidSubscriptionTransition;
use FountainTrade\Billing\Contracts\SubscriptionStatus;
use FountainTrade\Billing\Models\CheckoutSession;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Carbon;

final readonly class WebhookEventProcessor
{
    public function __construct(
        private PaymentProviderRegistry $providers,
        private SubscriptionManager $manager,
        private ManagesTenantContext $tenants,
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

        try {
            $result = $this->apply($event, $type, $state);
        } catch (PlanNotFound) {
            throw WebhookProcessingFailed::because('plan_not_found');
        } catch (InvalidSubscriptionTransition) {
            $result = 'transition_skipped';
        }

        $this->finish($event, in_array($result, ['not_linked', 'session_mismatch'], true) ? WebhookEvent::IGNORED : WebhookEvent::PROCESSED, $result === 'applied' ? null : $result);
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

        $isPaidActive = $subscription instanceof Subscription
            && $subscription->status === SubscriptionStatus::Active
            && $subscription->billing_mode === BillingMode::Paid;

        if (! $isPaidActive) {
            $this->activate($tenantId, $subscription, $state->planSlug, $source);
        }

        $subscription = Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->firstOrFail();

        $this->link($subscription, $event->provider, $state);
        $this->completeSession($session);

        return 'applied';
    }

    private function activate(int $tenantId, ?Subscription $subscription, string $planSlug, string $source): void
    {
        if ($subscription instanceof Subscription
            && $subscription->billing_mode === BillingMode::Paid
            && $subscription->status === SubscriptionStatus::PastDue) {
            $this->manager->recoverPayment($tenantId, $source);

            return;
        }

        try {
            $this->manager->activatePaid($tenantId, $planSlug, $source);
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

        match ($state->status) {
            ProviderSubscriptionStatus::Active => $paid && in_array($subscription->status, [SubscriptionStatus::PastDue, SubscriptionStatus::Suspended], true)
                ? $this->manager->recoverPayment($subscription->tenant_id, $source)
                : null,
            ProviderSubscriptionStatus::PastDue => $paid && $subscription->status === SubscriptionStatus::Active
                ? $this->manager->failPayment($subscription->tenant_id, $source)
                : null,
            ProviderSubscriptionStatus::Canceled => $subscription->status !== SubscriptionStatus::Canceled
                ? $this->manager->cancelFromProvider($subscription->tenant_id, $source)
                : null,
        };

        return 'applied';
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

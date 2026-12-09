<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use FountainTrade\Billing\Jobs\ProcessBillingWebhookEvent;
use FountainTrade\Billing\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class WebhookReceiver
{
    public function __construct(
        private PaymentProviderRegistry $providers,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  array<string, string>  $headers
     */
    public function receive(string $providerName, string $rawBody, array $headers): WebhookOutcome
    {
        $provider = $this->providers->get($providerName);

        if (! $provider instanceof PaymentProvider) {
            return WebhookOutcome::UnknownProvider;
        }

        try {
            $event = $provider->verifyWebhook($rawBody, $headers);
        } catch (InvalidWebhook) {
            return WebhookOutcome::Rejected;
        }

        $modeMatches = $event->livemode === $provider->mode()->isLive();

        try {
            $stored = WebhookEvent::query()->create([
                'provider' => $event->provider,
                'provider_event_id' => $event->eventId,
                'event_type' => $event->type->value,
                'livemode' => $event->livemode,
                'subscription_ref' => $event->subscriptionRef,
                'status' => $modeMatches ? WebhookEvent::RECEIVED : WebhookEvent::IGNORED,
                'attempts' => 0,
                'error_code' => $modeMatches ? null : 'livemode_mismatch',
                'payload' => $rawBody,
                'occurred_at' => Carbon::instance($event->occurredAt),
                'received_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return WebhookOutcome::Duplicate;
        }

        if (! $modeMatches) {
            $this->logger->warning('billing.webhook.livemode_mismatch', ['provider' => $event->provider, 'event' => $stored->id]);

            return WebhookOutcome::Accepted;
        }

        $this->dispatch($stored->id);

        return WebhookOutcome::Accepted;
    }

    public function dispatch(int $webhookEventId): void
    {
        try {
            ProcessBillingWebhookEvent::dispatch($webhookEventId);
        } catch (Throwable $exception) {
            $this->logger->error('billing.webhook.process_failed', ['event' => $webhookEventId, 'error' => $exception::class]);
        }
    }
}

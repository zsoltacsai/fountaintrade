<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use JsonException;
use RuntimeException;
use Throwable;

final class FakePaymentProvider implements PaymentProvider
{
    public const string NAME = 'fake';

    /**
     * @var array<string, ProviderSubscriptionState>
     */
    private array $subscriptions = [];

    private int $sequence = 0;

    private int $checkoutSequence = 0;

    private bool $checkoutFails = false;

    private bool $changesFail = false;

    private bool $loseNextCancelResponse = false;

    private ?Throwable $changeError = null;

    /**
     * @var list<SubscriptionChangeIntent>
     */
    private array $changes = [];

    /**
     * @var list<array{ref: string, cancel: bool, key: string}>
     */
    private array $cancelCalls = [];

    /**
     * @var list<array{ref: string, key: string}>
     */
    private array $cancelNowCalls = [];

    /**
     * @var list<string>
     */
    private array $expiredCheckouts = [];

    /**
     * @var list<string>
     */
    private array $changeAttemptKeys = [];

    private bool $credentialsMatch = true;

    private ProviderMode $mode = ProviderMode::Test;

    /**
     * @var array<string, list<ProviderInvoiceState>>
     */
    private array $invoices = [];

    /**
     * @var array<string, CheckoutIntent>
     */
    private array $checkouts = [];

    public function __construct(
        private readonly ConfigRepository $config,
        private readonly WebhookSignature $signature,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function mode(): ProviderMode
    {
        return $this->mode;
    }

    public function useMode(ProviderMode $mode): void
    {
        $this->mode = $mode;
    }

    public function credentialsMatchMode(): bool
    {
        return $this->credentialsMatch;
    }

    public function loseNextCancelResponse(): void
    {
        $this->loseNextCancelResponse = true;
    }

    public function failChanges(bool $fail = true, ?Throwable $with = null): void
    {
        $this->changesFail = $fail;
        $this->changeError = $fail ? $with : null;
    }

    /**
     * @return list<SubscriptionChangeIntent>
     */
    public function changeCalls(): array
    {
        return $this->changes;
    }

    /**
     * @return list<array{ref: string, cancel: bool, key: string}>
     */
    public function cancelCalls(): array
    {
        return $this->cancelCalls;
    }

    public function setCancelAtPeriodEnd(string $subscriptionRef, bool $cancel, string $operationKey): void
    {
        $this->guardChange();
        $this->cancelCalls[] = ['ref' => $subscriptionRef, 'cancel' => $cancel, 'key' => $operationKey];
        $this->rebuild($subscriptionRef, ['cancelAtPeriodEnd' => $cancel]);
    }

    /**
     * @return list<string>
     */
    public function changeAttemptKeys(): array
    {
        return $this->changeAttemptKeys;
    }

    public function changeSubscription(string $subscriptionRef, SubscriptionChangeIntent $change): void
    {
        $this->changeAttemptKeys[] = $change->operationKey;
        $this->guardChange();
        $this->changes[] = $change;
        $this->rebuild($subscriptionRef, [
            'planSlug' => $change->planSlug,
            'amountMinor' => $change->amountMinor,
            'currency' => $change->currency,
            'cycle' => $change->cycle->value,
        ]);
    }

    public function cancelNow(string $subscriptionRef, string $operationKey): void
    {
        $this->guardChange();
        $this->cancelNowCalls[] = ['ref' => $subscriptionRef, 'key' => $operationKey];

        if (isset($this->subscriptions[$subscriptionRef])) {
            $this->rebuild($subscriptionRef, ['status' => ProviderSubscriptionStatus::Canceled]);
        }

        if ($this->loseNextCancelResponse) {
            $this->loseNextCancelResponse = false;

            throw new RuntimeException('The fake provider lost the response.');
        }
    }

    public function expireCheckout(string $sessionRef): void
    {
        $this->guardChange();
        $this->expiredCheckouts[] = $sessionRef;
    }

    /**
     * @return list<string>
     */
    public function expiredCheckouts(): array
    {
        return $this->expiredCheckouts;
    }

    /**
     * @return list<array{ref: string, key: string}>
     */
    public function cancelNowCalls(): array
    {
        return $this->cancelNowCalls;
    }

    public function portalUrl(string $subscriptionRef, string $returnUrl): string
    {
        $this->guardChange();

        return 'https://portal.fake.test/'.$subscriptionRef.'?return='.rawurlencode($returnUrl);
    }

    public function failCheckouts(bool $fail = true): void
    {
        $this->checkoutFails = $fail;
    }

    public function matchCredentials(bool $match): void
    {
        $this->credentialsMatch = $match;
    }

    public function createCheckout(CheckoutIntent $intent): CheckoutRedirect
    {
        if ($this->checkoutFails) {
            throw new RuntimeException('The fake provider refused the checkout.');
        }

        $ref = 'cs_fake_'.str_pad((string) ++$this->checkoutSequence, 6, '0', STR_PAD_LEFT);
        $this->checkouts[$ref] = $intent;

        return new CheckoutRedirect($ref, $intent->successUrl);
    }

    public function checkoutIntent(string $sessionRef): ?CheckoutIntent
    {
        return $this->checkouts[$sessionRef] ?? null;
    }

    public function completeCheckout(string $sessionRef): ProviderSubscriptionState
    {
        $intent = $this->checkouts[$sessionRef];

        return $this->createSubscription($intent->clientReference, $intent->planSlug, null, false, $intent->amountMinor, $intent->currency, $intent->cycle->value, $intent->addons);
    }

    public function verifyWebhook(string $rawBody, array $headers): ProviderEvent
    {
        $secrets = $this->secrets();

        if (! $this->signature->verify($rawBody, $headers[WebhookSignature::HEADER] ?? null, $secrets, CarbonImmutable::now()->getTimestamp())) {
            throw InvalidWebhook::rejected();
        }

        try {
            $payload = json_decode($rawBody, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidWebhook::rejected();
        }

        if (! is_array($payload) || ! is_string($payload['id'] ?? null) || $payload['id'] === '' || ! is_string($payload['type'] ?? null)) {
            throw InvalidWebhook::rejected();
        }

        $subscription = $payload['subscription'] ?? null;
        $invoice = $payload['invoice'] ?? null;
        $created = $payload['created'] ?? null;

        return new ProviderEvent(
            provider: self::NAME,
            eventId: $payload['id'],
            type: ProviderEventType::fromProvider($payload['type']),
            livemode: ($payload['livemode'] ?? false) === true,
            subscriptionRef: is_string($subscription) && $subscription !== '' ? $subscription : null,
            invoiceRef: is_string($invoice) && $invoice !== '' ? $invoice : null,
            occurredAt: is_int($created) ? CarbonImmutable::createFromTimestamp($created) : CarbonImmutable::now(),
        );
    }

    public function retrieveSubscription(string $ref): ?ProviderSubscriptionState
    {
        return $this->subscriptions[$ref] ?? null;
    }

    /**
     * @param  list<string>  $addons
     */
    public function createSubscription(string $clientReference, string $planSlug, ?CarbonImmutable $currentPeriodEnd = null, bool $livemode = false, ?int $amountMinor = null, ?string $currency = null, ?string $cycle = null, array $addons = []): ProviderSubscriptionState
    {
        $ref = 'sub_fake_'.str_pad((string) ++$this->sequence, 6, '0', STR_PAD_LEFT);

        return $this->subscriptions[$ref] = new ProviderSubscriptionState(
            $ref,
            ProviderSubscriptionStatus::Active,
            $clientReference,
            $planSlug,
            $livemode,
            $currentPeriodEnd ?? CarbonImmutable::now()->addMonth(),
            $amountMinor,
            $currency,
            false,
            $cycle,
            'cus_fake_'.substr($clientReference, -6),
            $addons,
        );
    }

    public function setStatus(string $ref, ProviderSubscriptionStatus $status): void
    {
        $this->rebuild($ref, ['status' => $status]);
    }

    public function setCancelFlag(string $ref, bool $cancel): void
    {
        $this->rebuild($ref, ['cancelAtPeriodEnd' => $cancel]);
    }

    public function setPlan(string $ref, string $planSlug): void
    {
        $this->rebuild($ref, ['planSlug' => $planSlug]);
    }

    public function addPaidInvoice(string $subscriptionRef, string $invoiceRef, int $grossMinor, string $currency = 'HUF', bool $livemode = false, string $reason = 'subscription_cycle', int $taxMinor = 0, ?int $totalMinor = null): void
    {
        $this->invoices[$subscriptionRef][] = new ProviderInvoiceState(
            $invoiceRef,
            $livemode,
            $currency,
            $grossMinor,
            $taxMinor,
            CarbonImmutable::now()->subMonth(),
            CarbonImmutable::now(),
            CarbonImmutable::now(),
            $reason,
            $totalMinor,
        );
    }

    public function paidInvoices(string $subscriptionRef): array
    {
        return $this->invoices[$subscriptionRef] ?? [];
    }

    public function forget(string $ref): void
    {
        unset($this->subscriptions[$ref]);
    }

    private function guardChange(): void
    {
        if ($this->changesFail) {
            throw $this->changeError ?? new RuntimeException('The fake provider refused the change.');
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function rebuild(string $ref, array $overrides): void
    {
        $current = $this->subscriptions[$ref];

        $this->subscriptions[$ref] = new ProviderSubscriptionState(...[...get_object_vars($current), ...$overrides]);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array{body: string, headers: array<string, string>}
     */
    public function signedWebhook(array $event, ?int $timestamp = null, ?string $secret = null): array
    {
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $signature = $this->signature->sign($body, $secret ?? $this->secrets()[0] ?? '', $timestamp ?? CarbonImmutable::now()->getTimestamp());

        return ['body' => $body, 'headers' => [WebhookSignature::HEADER => $signature]];
    }

    /**
     * @return list<string>
     */
    private function secrets(): array
    {
        $secrets = $this->config->get('billing.webhook_secrets', []);

        return is_array($secrets) ? array_values(array_filter($secrets, static fn (mixed $secret): bool => is_string($secret) && $secret !== '')) : [];
    }
}

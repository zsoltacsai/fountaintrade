<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use JsonException;

final class StripePaymentProvider implements PaymentProvider
{
    public const string NAME = 'stripe';

    public const string SIGNATURE_HEADER = 'stripe-signature';

    private const string API_BASE = 'https://api.stripe.com';

    private const int MAX_INVOICE_PAGES = 50;

    public function __construct(
        private readonly ConfigRepository $config,
        private readonly HttpFactory $http,
        private readonly WebhookSignature $signature,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function mode(): ProviderMode
    {
        return $this->keyMode() ?? ProviderMode::Test;
    }

    public function credentialsMatchMode(): bool
    {
        $keyMode = $this->keyMode();
        $configured = $this->config->get('billing.mode', 'test') === 'live' ? ProviderMode::Live : ProviderMode::Test;

        return $keyMode === $configured && $this->webhookSecrets() !== [];
    }

    public function createCheckout(CheckoutIntent $intent): CheckoutRedirect
    {
        $currency = strtolower($intent->currency);
        $addons = $intent->addons;
        $subscriptionMetadata = ['client_reference' => $intent->clientReference, 'plan' => $intent->planSlug];

        if ($addons !== []) {
            $subscriptionMetadata['addons'] = implode(',', $addons);
        }

        $payload = [
            'mode' => 'subscription',
            'client_reference_id' => $intent->clientReference,
            'success_url' => $intent->successUrl,
            'cancel_url' => $intent->cancelUrl,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $currency,
                    'unit_amount' => ProviderMoney::stripeAmount($intent->amountMinor, $intent->currency),
                    'recurring' => ['interval' => $intent->cycle === BillingCycle::Yearly ? 'year' : 'month'],
                    'product_data' => ['name' => 'Vendolum '.$intent->planSlug.($addons === [] ? '' : ' + '.implode(', ', $addons))],
                ],
            ]],
            'metadata' => ['client_reference' => $intent->clientReference, 'plan' => $intent->planSlug],
            'subscription_data' => ['metadata' => $subscriptionMetadata],
        ];

        $body = $this->send('post', '/v1/checkout/sessions', $payload, $intent->operationKey);
        $id = $body['id'] ?? null;
        $url = $body['url'] ?? null;

        if (! is_string($id) || $id === '' || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw ProviderRequestFailed::malformed();
        }

        return new CheckoutRedirect($id, $url);
    }

    public function setCancelAtPeriodEnd(string $subscriptionRef, bool $cancel, string $operationKey): void
    {
        $this->send('post', '/v1/subscriptions/'.$this->subscriptionPath($subscriptionRef), ['cancel_at_period_end' => $cancel ? 'true' : 'false'], $operationKey);
    }

    public function cancelNow(string $subscriptionRef, string $operationKey): void
    {
        $path = '/v1/subscriptions/'.$this->subscriptionPath($subscriptionRef);

        try {
            $current = $this->send('get', $path);
        } catch (ProviderRequestFailed $exception) {
            if ($exception->status === 404) {
                return;
            }

            throw $exception;
        }

        if (($current['status'] ?? null) === 'canceled') {
            return;
        }

        try {
            $this->send('delete', $path, [], $operationKey);
        } catch (ProviderRequestFailed $exception) {
            if ($exception->status !== 404) {
                throw $exception;
            }
        }
    }

    public function expireCheckout(string $sessionRef): void
    {
        if (preg_match('/^cs_[A-Za-z0-9_]{1,200}$/', $sessionRef) !== 1) {
            throw ProviderRequestFailed::malformed();
        }

        $this->send('post', '/v1/checkout/sessions/'.$sessionRef.'/expire');
    }

    public function changeSubscription(string $subscriptionRef, SubscriptionChangeIntent $change): void
    {
        $productId = $this->productId();

        if ($productId === null) {
            throw new ProviderRequestFailed('missing_product');
        }

        $path = '/v1/subscriptions/'.$this->subscriptionPath($subscriptionRef);
        $current = $this->send('get', $path);
        $itemId = $current['items']['data'][0]['id'] ?? null;

        if (! is_string($itemId) || $itemId === '') {
            throw ProviderRequestFailed::malformed();
        }

        if ($this->alreadyApplied($current, $change)) {
            return;
        }

        $this->send('post', $path, [
            'items' => [[
                'id' => $itemId,
                'price_data' => [
                    'currency' => strtolower($change->currency),
                    'unit_amount' => ProviderMoney::stripeAmount($change->amountMinor, $change->currency),
                    'recurring' => ['interval' => $change->cycle === BillingCycle::Yearly ? 'year' : 'month'],
                    'product' => $productId,
                ],
            ]],
            ...$change->prorate
                ? ['proration_behavior' => 'always_invoice', 'payment_behavior' => 'error_if_incomplete']
                : ['proration_behavior' => 'none'],
            'metadata' => ['plan' => $change->planSlug],
        ], $change->operationKey);
    }

    /**
     * @param  array<string, mixed>  $current
     */
    private function alreadyApplied(array $current, SubscriptionChangeIntent $change): bool
    {
        [$amountMinor, $currency] = $this->priceOf($current);
        $item = is_array($current['items']['data'][0] ?? null) ? $current['items']['data'][0] : [];
        $interval = $item['price']['recurring']['interval'] ?? $item['plan']['interval'] ?? null;
        $metadata = is_array($current['metadata'] ?? null) ? $current['metadata'] : [];

        return $amountMinor === $change->amountMinor
            && $currency === strtoupper($change->currency)
            && $interval === ($change->cycle === BillingCycle::Yearly ? 'year' : 'month')
            && ($metadata['plan'] ?? null) === $change->planSlug;
    }

    public function portalUrl(string $subscriptionRef, string $returnUrl): string
    {
        $customer = $this->send('get', '/v1/subscriptions/'.$this->subscriptionPath($subscriptionRef))['customer'] ?? null;

        if (! is_string($customer) || $customer === '') {
            throw ProviderRequestFailed::malformed();
        }

        $url = $this->send('post', '/v1/billing_portal/sessions', ['customer' => $customer, 'return_url' => $returnUrl])['url'] ?? null;

        return is_string($url) && str_starts_with($url, 'https://') ? $url : throw ProviderRequestFailed::malformed();
    }

    public function paidInvoices(string $subscriptionRef): array
    {
        $invoices = [];

        foreach ($this->paidInvoiceObjects($subscriptionRef) as $invoice) {
            if (! is_string($invoice['id'] ?? null) || ! is_string($invoice['currency'] ?? null) || ! is_int($invoice['total'] ?? null)) {
                continue;
            }

            $paidAmount = is_int($invoice['amount_paid'] ?? null) ? $invoice['amount_paid'] : $invoice['total'];
            $gross = ProviderMoney::fromStripe($paidAmount, $invoice['currency']);
            $total = ProviderMoney::fromStripe($invoice['total'], $invoice['currency']);
            $tax = ProviderMoney::fromStripe($this->invoiceTax($invoice), $invoice['currency']);

            if ($gross === null || $tax === null) {
                continue;
            }

            $period = is_array($invoice['lines']['data'][0]['period'] ?? null) ? $invoice['lines']['data'][0]['period'] : [];
            $paidAt = $invoice['status_transitions']['paid_at'] ?? null;

            $invoices[] = new ProviderInvoiceState(
                $invoice['id'],
                ($invoice['livemode'] ?? false) === true,
                strtoupper($invoice['currency']),
                $gross,
                $tax,
                is_int($period['start'] ?? null) ? CarbonImmutable::createFromTimestamp($period['start']) : null,
                is_int($period['end'] ?? null) ? CarbonImmutable::createFromTimestamp($period['end']) : null,
                is_int($paidAt) ? CarbonImmutable::createFromTimestamp($paidAt) : null,
                $this->stringOrNull($invoice['billing_reason'] ?? null),
                $total,
            );
        }

        return $invoices;
    }

    /**
     * @return list<array<mixed>>
     */
    private function paidInvoiceObjects(string $subscriptionRef): array
    {
        $objects = [];
        $startingAfter = null;

        for ($page = 0; $page < self::MAX_INVOICE_PAGES; $page++) {
            $query = '/v1/invoices?status=paid&limit=100&subscription='.$this->subscriptionPath($subscriptionRef).($startingAfter === null ? '' : '&starting_after='.rawurlencode($startingAfter));
            $body = $this->send('get', $query);
            $data = is_array($body['data'] ?? null) ? $body['data'] : [];
            $last = null;

            foreach ($data as $invoice) {
                if (is_array($invoice)) {
                    $objects[] = $invoice;
                    $last = is_string($invoice['id'] ?? null) ? $invoice['id'] : $last;
                }
            }

            if (($body['has_more'] ?? false) !== true) {
                return $objects;
            }

            if ($last === null) {
                throw ProviderRequestFailed::malformed();
            }

            $startingAfter = $last;
        }

        throw ProviderRequestFailed::malformed();
    }

    /**
     * @param  array<mixed>  $invoice
     */
    private function invoiceTax(array $invoice): int
    {
        if (is_int($invoice['tax'] ?? null)) {
            return $invoice['tax'];
        }

        $taxes = is_array($invoice['total_taxes'] ?? null) ? $invoice['total_taxes'] : [];

        return array_sum(array_map(static fn (mixed $tax): int => is_array($tax) && is_int($tax['amount'] ?? null) ? $tax['amount'] : 0, $taxes));
    }

    public function verifyWebhook(string $rawBody, array $headers): ProviderEvent
    {
        if (! $this->signature->verify($rawBody, $headers[self::SIGNATURE_HEADER] ?? null, $this->webhookSecrets(), CarbonImmutable::now()->getTimestamp())) {
            throw InvalidWebhook::rejected();
        }

        try {
            $payload = json_decode($rawBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidWebhook::rejected();
        }

        if (! is_array($payload) || ! is_string($payload['id'] ?? null) || $payload['id'] === '' || ! is_string($payload['type'] ?? null)) {
            throw InvalidWebhook::rejected();
        }

        $object = is_array($payload['data']['object'] ?? null) ? $payload['data']['object'] : [];
        $type = $this->eventType($payload['type']);
        $created = $payload['created'] ?? null;

        return new ProviderEvent(
            provider: self::NAME,
            eventId: $payload['id'],
            type: $type,
            livemode: ($payload['livemode'] ?? false) === true,
            subscriptionRef: $this->subscriptionRef($payload['type'], $object),
            invoiceRef: str_starts_with($payload['type'], 'invoice.') ? $this->stringOrNull($object['id'] ?? null) : null,
            occurredAt: is_int($created) ? CarbonImmutable::createFromTimestamp($created) : CarbonImmutable::now(),
        );
    }

    public function retrieveSubscription(string $ref): ?ProviderSubscriptionState
    {
        if (preg_match('/^sub_[A-Za-z0-9]{1,64}$/', $ref) !== 1) {
            return null;
        }

        try {
            $body = $this->send('get', '/v1/subscriptions/'.$ref);
        } catch (ProviderRequestFailed $exception) {
            if ($exception->status === 404) {
                return null;
            }

            throw $exception;
        }

        $metadata = is_array($body['metadata'] ?? null) ? $body['metadata'] : [];
        $clientReference = $metadata['client_reference'] ?? null;
        $plan = $metadata['plan'] ?? null;
        $status = $body['status'] ?? null;

        if (! is_string($clientReference) || $clientReference === '' || ! is_string($plan) || $plan === '' || ! is_string($status)) {
            throw ProviderRequestFailed::malformed();
        }

        $item = is_array($body['items']['data'][0] ?? null) ? $body['items']['data'][0] : [];
        $interval = $item['price']['recurring']['interval'] ?? $item['plan']['interval'] ?? null;
        $customer = $body['customer'] ?? null;
        $periodEnd = $body['current_period_end'] ?? $body['items']['data'][0]['current_period_end'] ?? null;
        [$amountMinor, $currency] = $this->priceOf($body);

        return new ProviderSubscriptionState(
            $this->stringOrNull($body['id'] ?? null) ?? $ref,
            $this->subscriptionStatus($status),
            $clientReference,
            $plan,
            ($body['livemode'] ?? false) === true,
            is_int($periodEnd) ? CarbonImmutable::createFromTimestamp($periodEnd) : null,
            $amountMinor,
            $currency,
            ($body['cancel_at_period_end'] ?? false) === true,
            match ($interval) {
                'month' => 'monthly',
                'year' => 'yearly',
                default => null,
            },
            is_string($customer) && $customer !== '' ? $customer : null,
            $this->addonsFrom($metadata['addons'] ?? null),
        );
    }

    /**
     * @return list<string>
     */
    private function addonsFrom(mixed $value): array
    {
        if (! is_string($value) || $value === '') {
            return [];
        }

        $slugs = array_values(array_unique(array_filter(
            explode(',', $value),
            static fn (string $slug): bool => preg_match('/^[a-z0-9-]{1,64}$/', $slug) === 1,
        )));
        sort($slugs);

        return $slugs;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $payload = [], ?string $idempotencyKey = null): array
    {
        $key = $this->secretKey();

        if ($key === null) {
            throw new ProviderRequestFailed('missing_credentials');
        }

        $request = $this->http->baseUrl(self::API_BASE)
            ->withToken($key)
            ->withHeaders(array_filter([
                'Stripe-Version' => $this->apiVersion(),
                'Idempotency-Key' => $idempotencyKey,
            ]))
            ->connectTimeout(5)
            ->timeout(20);

        try {
            $response = match ($method) {
                'post' => $this->postForm($request, $path, $payload),
                'delete' => $request->delete($path),
                default => $request->get($path),
            };
        } catch (ConnectionException) {
            throw ProviderRequestFailed::unreachable();
        }

        if (! $response->successful()) {
            $code = $response->json('error.code') ?? $response->json('error.type');

            throw ProviderRequestFailed::status($response->status(), is_string($code) ? $code : null);
        }

        $body = $response->json();

        return is_array($body) ? $body : throw ProviderRequestFailed::malformed();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postForm(PendingRequest $request, string $path, array $payload): Response
    {
        return $request->asForm()->retry(2, 250, static fn (\Throwable $exception): bool => $exception instanceof ConnectionException, throw: false)->post($path, $payload);
    }

    private function subscriptionPath(string $ref): string
    {
        return preg_match('/^sub_[A-Za-z0-9]{1,64}$/', $ref) === 1 ? $ref : throw ProviderRequestFailed::malformed();
    }

    private function eventType(string $type): ProviderEventType
    {
        return match ($type) {
            'checkout.session.completed' => ProviderEventType::CheckoutCompleted,
            'customer.subscription.updated', 'customer.subscription.created' => ProviderEventType::SubscriptionUpdated,
            'customer.subscription.deleted' => ProviderEventType::SubscriptionCanceled,
            'invoice.paid', 'invoice.payment_succeeded' => ProviderEventType::InvoicePaid,
            'invoice.payment_failed' => ProviderEventType::InvoicePaymentFailed,
            'charge.refunded' => ProviderEventType::RefundCreated,
            default => ProviderEventType::Unknown,
        };
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function subscriptionRef(string $type, array $object): ?string
    {
        if (str_starts_with($type, 'customer.subscription.')) {
            return $this->stringOrNull($object['id'] ?? null);
        }

        return $this->stringOrNull($object['subscription'] ?? null)
            ?? $this->stringOrNull($object['parent']['subscription_details']['subscription'] ?? null);
    }

    private function subscriptionStatus(string $status): ProviderSubscriptionStatus
    {
        return match ($status) {
            'active', 'trialing' => ProviderSubscriptionStatus::Active,
            'canceled', 'incomplete_expired' => ProviderSubscriptionStatus::Canceled,
            'paused' => ProviderSubscriptionStatus::Paused,
            default => ProviderSubscriptionStatus::PastDue,
        };
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: int|null, 1: string|null}
     */
    private function priceOf(array $body): array
    {
        $item = is_array($body['items']['data'][0] ?? null) ? $body['items']['data'][0] : [];
        $price = $item['price'] ?? $item['plan'] ?? $body['plan'] ?? null;

        if (! is_array($price)) {
            return [null, null];
        }

        $unit = $price['unit_amount'] ?? $price['amount'] ?? null;
        $currency = is_string($price['currency'] ?? null) ? strtoupper($price['currency']) : null;
        $quantity = $item['quantity'] ?? 1;

        if (! is_int($unit) || $currency === null || $quantity !== 1) {
            return [null, $currency];
        }

        return [ProviderMoney::fromStripe($unit, $currency), $currency];
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function secretKey(): ?string
    {
        $key = $this->config->get('billing.stripe.secret_key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    private function keyMode(): ?ProviderMode
    {
        $key = $this->secretKey();

        return match (true) {
            $key === null => null,
            preg_match('/^(sk|rk)_test_/', $key) === 1 => ProviderMode::Test,
            preg_match('/^(sk|rk)_live_/', $key) === 1 => ProviderMode::Live,
            default => null,
        };
    }

    private function productId(): ?string
    {
        $id = $this->config->get('billing.stripe.product_id');

        return is_string($id) && preg_match('/^prod_[A-Za-z0-9]{1,64}$/', $id) === 1 ? $id : null;
    }

    private function apiVersion(): ?string
    {
        foreach (['billing.stripe.api_version', 'billing.stripe.pinned_api_version'] as $key) {
            $version = $this->config->get($key);

            if (is_string($version) && trim($version) !== '') {
                return trim($version);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function webhookSecrets(): array
    {
        $secrets = $this->config->get('billing.webhook_secrets', []);

        return is_array($secrets) ? array_values(array_filter($secrets, static fn (mixed $secret): bool => is_string($secret) && $secret !== '')) : [];
    }
}

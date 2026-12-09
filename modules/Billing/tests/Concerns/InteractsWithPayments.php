<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Concerns;

use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Payments\FakePaymentProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;

trait InteractsWithPayments
{
    protected const string SECRET = 'whsec_test_secret';

    protected function enableCheckout(): void
    {
        $this->enableBilling();
        $this->enableFeature('billing.checkout');
        config(['billing.webhook_secrets' => [self::SECRET]]);
    }

    protected function fake(): FakePaymentProvider
    {
        return $this->app->make(FakePaymentProvider::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function webhookEvent(string $id, string $type, ?string $subscriptionRef, bool $livemode = false): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'livemode' => $livemode,
            'subscription' => $subscriptionRef,
            'invoice' => 'in_'.$id,
            'created' => time(),
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     * @return TestResponse<JsonResponse>
     */
    protected function postWebhook(array $event, ?string $secret = null, ?int $timestamp = null, string $provider = 'fake'): TestResponse
    {
        $signed = $this->fake()->signedWebhook($event, $timestamp, $secret);

        return $this->call(
            'POST',
            '/billing/webhooks/'.$provider,
            [],
            [],
            [],
            ['HTTP_X_BILLING_SIGNATURE' => $signed['headers']['x-billing-signature'], 'CONTENT_TYPE' => 'application/json'],
            $signed['body'],
        );
    }

    protected function subscriptionOf(int $tenantId): Subscription
    {
        return Subscription::withoutTenantScope()->where('tenant_id', $tenantId)->firstOrFail();
    }
}

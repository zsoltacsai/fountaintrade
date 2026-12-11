<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightSection;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Contracts\Config\Repository;

final readonly class BillingSection implements PreflightSection
{
    private const string FAKE_PROVIDER = 'fake';

    private const string STRIPE_PROVIDER = 'stripe';

    private const int MIN_IDENTITY_KEY_LENGTH = 32;

    public function __construct(private Repository $config, private FeatureFlags $flags) {}

    public function name(): string
    {
        return 'billing';
    }

    public function results(): array
    {
        $mode = $this->config->get('billing.mode');
        $provider = (string) $this->config->get('billing.payment_provider');

        return [
            $this->mode($mode, $provider),
            $this->webhookSecrets($provider),
            ...$this->stripeKey($provider, $mode),
            ...$this->stripeProduct($provider),
            ...$this->stripeApiVersion($provider),
            $this->identityKey(),
            ...$this->liveInvoicing($mode),
            CheckResult::when(
                ! $this->active('billing.checkout'),
                'billing-checkout-flag',
                'The billing.checkout flag is off on the platform.',
                'The billing.checkout flag is on: payments can start; this needs the owner decision (the pilot runs without payment).',
                CheckStatus::Warn,
            ),
        ];
    }

    private function mode(mixed $mode, string $provider): CheckResult
    {
        if (! in_array($mode, ['test', 'live'], true)) {
            return CheckResult::fail('billing-mode', 'BILLING_MODE must be test or live: any other value silently behaves as test.');
        }

        if ($mode === 'live' && $provider === self::FAKE_PROVIDER) {
            return CheckResult::fail('billing-mode', 'BILLING_MODE is live but BILLING_PAYMENT_PROVIDER is the fake provider.');
        }

        return $mode === 'live'
            ? CheckResult::warn('billing-mode', 'BILLING_MODE is live: payments are real; this needs the owner decision (the pilot runs in test mode).')
            : CheckResult::ok('billing-mode', 'BILLING_MODE is test.');
    }

    private function webhookSecrets(string $provider): CheckResult
    {
        $secrets = $this->config->get('billing.webhook_secrets');
        $configured = is_array($secrets) && $secrets !== [];

        if ($provider === self::FAKE_PROVIDER || $provider === '') {
            return CheckResult::ok('billing-webhook-secrets', 'No real payment provider is configured, so no webhook secret is required.');
        }

        return CheckResult::when($configured, 'billing-webhook-secrets', 'BILLING_WEBHOOK_SECRETS is set.', 'BILLING_WEBHOOK_SECRETS is empty for a real payment provider.');
    }

    /**
     * @return list<CheckResult>
     */
    private function stripeKey(string $provider, mixed $mode): array
    {
        if ($provider !== self::STRIPE_PROVIDER) {
            return [];
        }

        $key = $this->config->get('billing.stripe.secret_key');
        $key = is_string($key) ? trim($key) : '';

        if ($key === '') {
            return [CheckResult::fail('billing-stripe-key', 'STRIPE_SECRET_KEY is empty while the Stripe provider is configured.')];
        }

        $keyMode = match (true) {
            preg_match('/^(sk|rk)_test_/', $key) === 1 => 'test',
            preg_match('/^(sk|rk)_live_/', $key) === 1 => 'live',
            default => null,
        };

        if ($keyMode === null) {
            return [CheckResult::fail('billing-stripe-key', 'STRIPE_SECRET_KEY is not a Stripe secret or restricted key.')];
        }

        return [CheckResult::when(
            $keyMode === $mode,
            'billing-stripe-key',
            "The Stripe key is a {$keyMode} key and matches BILLING_MODE.",
            'The Stripe key mode does not match BILLING_MODE: a test key needs BILLING_MODE=test and a live key BILLING_MODE=live.',
        )];
    }

    /**
     * @return list<CheckResult>
     */
    private function stripeProduct(string $provider): array
    {
        if ($provider !== self::STRIPE_PROVIDER) {
            return [];
        }

        $product = $this->config->get('billing.stripe.product_id');

        return [CheckResult::when(
            is_string($product) && preg_match('/^prod_[A-Za-z0-9]{1,64}$/', trim($product)) === 1,
            'billing-stripe-product',
            'STRIPE_PRODUCT_ID is set.',
            'STRIPE_PRODUCT_ID is missing or not a Stripe product id (prod_...): plan changes cannot be made.',
        )];
    }

    /**
     * @return list<CheckResult>
     */
    private function stripeApiVersion(string $provider): array
    {
        if ($provider !== self::STRIPE_PROVIDER) {
            return [];
        }

        $version = $this->config->get('billing.stripe.api_version');
        $version = is_string($version) ? trim($version) : '';
        $pinned = $this->config->get('billing.stripe.pinned_api_version');

        if ($version === '') {
            return [CheckResult::fail('billing-stripe-api-version', 'STRIPE_API_VERSION is empty: the Stripe account default version would apply unpinned.')];
        }

        return [CheckResult::when(
            $version === $pinned,
            'billing-stripe-api-version',
            'STRIPE_API_VERSION is the pinned, tested version.',
            'STRIPE_API_VERSION differs from the version the adapter was tested against: align it, and the webhook endpoint version, before charging.',
        )];
    }

    /**
     * @return list<CheckResult>
     */
    private function liveInvoicing(mixed $mode): array
    {
        if ($mode !== 'live') {
            return [];
        }

        $vatStatus = $this->config->get('billing.platform_vat_status');

        return [
            CheckResult::when(
                $this->active('billing.platform-invoicing'),
                'billing-live-invoicing',
                'The billing.platform-invoicing flag is on, so live charges are recorded in the invoice ledger.',
                'BILLING_MODE is live but the billing.platform-invoicing flag is off: live charges would have no invoice record and no tax treatment.',
                CheckStatus::Warn,
            ),
            CheckResult::when(
                in_array($vatStatus, ['aam', 'vat_registered'], true),
                'billing-platform-vat-status',
                'BILLING_PLATFORM_VAT_STATUS is aam or vat_registered; the accountant must confirm it before live charging.',
                'BILLING_PLATFORM_VAT_STATUS is not aam or vat_registered: the tax treatment of live invoices is undefined.',
            ),
        ];
    }

    private function identityKey(): CheckResult
    {
        $key = $this->config->get('billing.identity_key');
        $length = is_string($key) ? strlen(trim($key)) : 0;

        if ($length >= self::MIN_IDENTITY_KEY_LENGTH) {
            return CheckResult::ok('billing-identity-key', 'BILLING_IDENTITY_KEY is set.');
        }

        if ($this->active('billing.trial')) {
            return CheckResult::fail('billing-identity-key', 'BILLING_IDENTITY_KEY is missing or too short while billing.trial is on: no trial can start.');
        }

        return CheckResult::warn('billing-identity-key', 'BILLING_IDENTITY_KEY is missing or too short: it must be set before billing.trial is turned on.');
    }

    private function active(string $flag): bool
    {
        return $this->flags->defined($flag) && $this->flags->active($flag, FeatureContext::platform());
    }
}

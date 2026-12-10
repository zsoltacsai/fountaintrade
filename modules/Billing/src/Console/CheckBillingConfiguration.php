<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use FountainTrade\Billing\Payments\CheckoutConfigurationCheck;
use FountainTrade\Billing\Payments\DuplicateSubscriptionAlerts;
use FountainTrade\Billing\Payments\PaymentProviderRegistry;
use Illuminate\Console\Command;

final class CheckBillingConfiguration extends Command
{
    public const string NAME = 'ft:billing:payments:check';

    protected $signature = self::NAME;

    protected $description = 'Check that the payment provider, the billing mode and the credentials agree; fails when the checkout would be closed.';

    public function handle(CheckoutConfigurationCheck $check, PaymentProviderRegistry $providers, DuplicateSubscriptionAlerts $duplicates): int
    {
        $open = $duplicates->open();

        if ($open > 0) {
            $this->components->warn(sprintf('Duplicate provider subscriptions waiting for a manual decision: %d (see the billing runbook).', $open));
        }

        $this->components->info(sprintf(
            'Provider: %s, billing mode: %s, environment: %s.',
            $providers->configuredName(),
            config('billing.mode') === 'live' ? 'live' : 'test',
            app()->environment(),
        ));

        if (! $check->usesRealProvider()) {
            $this->components->warn('No real payment provider is configured: the checkout stays closed in production.');

            return self::SUCCESS;
        }

        $problem = $check->problem();

        if ($problem !== null) {
            $this->components->error('The checkout is closed: '.$problem.'.');

            return self::FAILURE;
        }

        $this->components->info('The payment configuration is consistent.');

        return self::SUCCESS;
    }
}

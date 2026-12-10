<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Payments\CheckoutConfigurationCheck;
use FountainTrade\Billing\Payments\DuplicateSubscriptionAlerts;
use FountainTrade\Billing\Payments\ProviderReconciler;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;

final class RunPayments extends Command
{
    public const string NAME = 'ft:billing:payments:run';

    public const string FLAG = 'billing.checkout';

    protected $signature = self::NAME;

    protected $description = 'Compare the provider state with the local subscriptions and drop old webhook payloads.';

    public function handle(ProviderReconciler $reconciler, CheckoutConfigurationCheck $check, DuplicateSubscriptionAlerts $duplicates, LoggerInterface $logger): int
    {
        $problem = $check->problem();

        if ($problem !== null) {
            $logger->warning('billing.config.checkout_closed', ['reason' => $problem]);
        }

        $open = $duplicates->open();

        if ($open > 0) {
            $logger->error('billing.payment.duplicate_subscriptions_open', ['count' => $open]);
            $this->components->warn(sprintf('Duplicate provider subscriptions waiting for a manual decision: %d.', $open));
        }

        $now = CarbonImmutable::now();
        $result = $reconciler->reconcile($now);
        $pruned = $reconciler->prunePayloads($now);

        $this->components->info(sprintf('Subscriptions checked: %d, drifted: %d, webhook payloads dropped: %d.', $result['checked'], $result['drifted'], $pruned));

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Delivery\DeliveryReconciler;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final class ReconcileInvoiceDeliveries extends Command
{
    public const string NAME = 'ft:invoicing:reconcile-deliveries';

    protected $signature = 'ft:invoicing:reconcile-deliveries
        {--dry-run : Report what would change without changing anything}';

    protected $description = 'Re-dispatch invoice deliveries stuck as queued, and close the ones stuck as queued for too long or as sending without a provider answer';

    public function handle(DeliveryReconciler $reconciler, ConfigRepository $config): int
    {
        $result = $reconciler->reconcile(
            CarbonImmutable::now(),
            max(1, (int) $config->get('invoicing.delivery.redispatch_after_minutes', 10)),
            max(1, (int) $config->get('invoicing.delivery.sending_unconfirmed_after_minutes', 30)),
            max(1, (int) $config->get('invoicing.delivery.queued_expires_after_hours', 24)),
            $this->option('dry-run') === true,
        );

        $this->info(sprintf(
            '%s %d queued deliveries re-dispatched, %d sending deliveries marked unconfirmed, %d queued deliveries expired.',
            $this->option('dry-run') === true ? 'Would have:' : 'Done:',
            $result['redispatched'],
            $result['unconfirmed'],
            $result['expired'],
        ));

        return self::SUCCESS;
    }
}

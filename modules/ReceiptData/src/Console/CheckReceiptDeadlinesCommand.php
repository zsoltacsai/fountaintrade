<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Services\ReceiptDeadlineMonitor;
use Illuminate\Console\Command;

final class CheckReceiptDeadlinesCommand extends Command
{
    public const string NAME = 'ft:receipt-data:check-deadlines';

    protected $signature = 'ft:receipt-data:check-deadlines';

    protected $description = 'Warn about NAV eNyugta daily reports that are not accepted and are close to or past the 3 calendar day deadline';

    public function handle(ManagesTenantContext $tenants, ReceiptDeadlineMonitor $monitor): int
    {
        $raised = 0;
        $now = CarbonImmutable::now();

        $tenants->forEachTenant(function (string $tenantId) use ($monitor, $now, &$raised): void {
            if (! NavReceiptEndpoint::productionAllowed()) {
                return;
            }

            $raised += count($monitor->check((int) $tenantId, $now));
        });

        $this->info(sprintf('Raised %d deadline alert(s).', $raised));

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Console;

use FountainTrade\Customers\Jobs\BackfillCustomerTaxNumberClaim;
use Illuminate\Console\Command;

final class BackfillCustomerTaxNumberClaims extends Command
{
    public const string NAME = 'ft:customers:backfill-tax-number-claim';

    protected $signature = self::NAME;

    protected $description = 'Queue the claiming of the unique tax number slot of existing customers (the oldest customer keeps a duplicated tax number, the others stay unclaimed)';

    public function handle(): int
    {
        $this->info(sprintf('Queued the tax number claim backfill for %d tenants.', BackfillCustomerTaxNumberClaim::dispatchForTenants()));

        return self::SUCCESS;
    }
}

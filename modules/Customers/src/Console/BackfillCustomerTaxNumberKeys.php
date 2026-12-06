<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Console;

use FountainTrade\Customers\Jobs\BackfillCustomerTaxNumberKey;
use Illuminate\Console\Command;

final class BackfillCustomerTaxNumberKeys extends Command
{
    public const string NAME = 'ft:customers:backfill-tax-number-key';

    protected $signature = self::NAME;

    protected $description = 'Queue the backfill of the normalized tax number key of existing customers';

    public function handle(): int
    {
        $this->info(sprintf('Queued the tax number key backfill for %d tenants.', BackfillCustomerTaxNumberKey::dispatchForTenants()));

        return self::SUCCESS;
    }
}

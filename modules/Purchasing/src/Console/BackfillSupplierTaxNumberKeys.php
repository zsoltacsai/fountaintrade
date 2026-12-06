<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Console;

use FountainTrade\Purchasing\Jobs\BackfillSupplierTaxNumberKey;
use Illuminate\Console\Command;

final class BackfillSupplierTaxNumberKeys extends Command
{
    public const string NAME = 'ft:purchasing:backfill-supplier-tax-number-key';

    protected $signature = self::NAME;

    protected $description = 'Queue the backfill of the normalized tax number key of existing suppliers';

    public function handle(): int
    {
        $this->info(sprintf('Queued the supplier tax number key backfill for %d tenants.', BackfillSupplierTaxNumberKey::dispatchForTenants()));

        return self::SUCCESS;
    }
}

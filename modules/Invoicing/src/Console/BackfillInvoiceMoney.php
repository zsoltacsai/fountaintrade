<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Console;

use FountainTrade\Invoicing\Jobs\BackfillInvoiceLineMoneyColumns;
use FountainTrade\Invoicing\Jobs\BackfillInvoiceMoneyColumns;
use Illuminate\Console\Command;

final class BackfillInvoiceMoney extends Command
{
    public const string NAME = 'ft:invoicing:backfill-money-columns';

    protected $signature = self::NAME;

    protected $description = 'Queue the copy of the invoice and invoice line amounts into the 64-bit amount columns';

    public function handle(): int
    {
        $this->info(sprintf(
            'Queued the amount backfill for %d invoice and %d invoice line tenants.',
            BackfillInvoiceMoneyColumns::dispatchForTenants(),
            BackfillInvoiceLineMoneyColumns::dispatchForTenants(),
        ));

        return self::SUCCESS;
    }
}

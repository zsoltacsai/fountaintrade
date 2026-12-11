<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Invoices\InvoiceExporter;
use Illuminate\Console\Command;

final class ExportInvoices extends Command
{
    public const string NAME = 'ft:billing:invoices:export';

    protected $signature = self::NAME.' {month : The month to export as YYYY-MM} {--test : Include invoices recorded from test mode payments}';

    protected $description = 'Print the paid platform invoice records of a month as CSV for manual issuing.';

    public function handle(InvoiceExporter $exporter): int
    {
        $argument = (string) $this->argument('month');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $argument) === 1 ? CarbonImmutable::createFromFormat('!Y-m', $argument) : null;

        if (! $month instanceof CarbonImmutable) {
            $this->components->error('The month must be given as YYYY-MM.');

            return self::INVALID;
        }

        $this->output->write($exporter->csv($month, (bool) $this->option('test')));

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Console;

use FountainTrade\InvoicingOwn\Jobs\ProcessTaxReport;
use FountainTrade\InvoicingOwn\Reporting\DueTaxReports;
use Illuminate\Console\Command;

final class ProcessTaxReports extends Command
{
    public const string NAME = 'ft:invoicing-own:process-tax-reports';

    protected $signature = self::NAME.' {--limit=200 : Maximum number of reports queued per run} {--tenant= : Queue only this tenant id}';

    protected $description = 'Queue the due tax authority reports of issued own documents: first submissions, result checks and recoveries.';

    public function handle(DueTaxReports $due): int
    {
        $limit = $this->option('limit');
        $tenant = $this->option('tenant');

        if (! is_string($limit) || ! ctype_digit($limit) || (int) $limit < 1 || (int) $limit > 1000 || ($tenant !== null && (! is_string($tenant) || ! ctype_digit($tenant)))) {
            $this->components->error('The limit must be an integer from 1 to 1000 and the tenant a positive integer.');

            return self::INVALID;
        }

        $queued = 0;

        foreach ($due->find((int) $limit, $tenant === null ? null : (int) $tenant) as $row) {
            ProcessTaxReport::dispatch($row['tenant_id'], $row['id']);
            $queued++;
        }

        $this->components->info(sprintf('Tax reports queued: %d.', $queued));

        return self::SUCCESS;
    }
}

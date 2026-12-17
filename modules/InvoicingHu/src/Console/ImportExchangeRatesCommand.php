<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Console;

use Carbon\CarbonImmutable;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateImporter;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateImportFailed;
use Illuminate\Console\Command;

final class ImportExchangeRatesCommand extends Command
{
    protected $signature = 'ft:invoicing-hu:import-rates {source=all : mnb, ecb or all} {--days=10 : how many days back the MNB window starts} {--history : import the ECB 90-day history}';

    protected $description = 'Import the published MNB and ECB exchange rates for the foreign currencies of the Hungarian invoice profile.';

    public function handle(ExchangeRateImporter $importer): int
    {
        $source = (string) $this->argument('source');

        if (! in_array($source, ['all', 'mnb', 'ecb'], true)) {
            $this->components->error('The source must be mnb, ecb or all.');

            return self::INVALID;
        }

        $today = CarbonImmutable::now('Europe/Budapest')->startOfDay();
        $days = max(1, min(90, (int) $this->option('days')));

        try {
            if ($source !== 'ecb') {
                $this->components->info('MNB rates stored: '.$importer->importMnb($today->subDays($days), $today));
            }

            if ($source !== 'mnb') {
                $this->components->info('ECB rates stored: '.$importer->importEcb((bool) $this->option('history')));
            }
        } catch (ExchangeRateImportFailed $failure) {
            $this->components->error($failure->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

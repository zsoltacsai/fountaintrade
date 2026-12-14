<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Database\Seeders\CountryVatSeeder;
use Illuminate\Console\Command;

final class SeedReferenceData extends Command
{
    public const string NAME = 'ft:reference:seed';

    protected $signature = self::NAME;

    protected $description = 'Seed countries and VAT rates reference data';

    public function handle(CountryVatSeeder $seeder): int
    {
        $seeder->run();

        $this->info('Countries and VAT rates seeded.');

        return self::SUCCESS;
    }
}

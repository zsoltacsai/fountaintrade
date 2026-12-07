<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use FountainTrade\Billing\Prices\InitialPriceSeeder;
use Illuminate\Console\Command;

final class SeedPriceList extends Command
{
    public const string NAME = 'ft:billing:prices:seed';

    protected $signature = 'ft:billing:prices:seed';

    protected $description = 'Seed the first price list version from the plan catalog (idempotent)';

    public function handle(InitialPriceSeeder $seeder): int
    {
        $created = $seeder->seed();

        $this->info(sprintf('Price list seeded (%d new rows).', $created));

        return self::SUCCESS;
    }
}

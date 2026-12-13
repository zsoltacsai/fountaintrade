<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use FountainTrade\Billing\Prices\InitialPriceSeeder;
use Illuminate\Console\Command;

final class SeedPriceList extends Command
{
    public const string NAME = 'ft:billing:prices:seed';

    protected $signature = 'ft:billing:prices:seed';

    protected $description = 'Seed the first price list version, or a draft version when the plan catalog prices changed (idempotent)';

    public function handle(InitialPriceSeeder $seeder): int
    {
        $created = $seeder->seed();

        $this->info(sprintf('Price list seeded (%d new rows).', $created));

        $draft = $seeder->seedDraftVersionForChangedPrices();

        if ($draft !== null) {
            $this->info(sprintf('Draft price version %d created for the changed plan catalog (not active).', $draft));
        }

        return self::SUCCESS;
    }
}

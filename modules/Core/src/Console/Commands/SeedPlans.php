<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Database\Seeders\PlanSeeder;
use FountainTrade\Core\Entitlements\EntitlementCache;
use Illuminate\Console\Command;

final class SeedPlans extends Command
{
    public const string NAME = 'ft:plans:seed';

    protected $signature = 'ft:plans:seed';

    protected $description = 'Seed subscription plans and addons (idempotent)';

    public function handle(PlanSeeder $seeder, EntitlementCache $cache): int
    {
        $seeder->run();
        $cache->forgetCatalog();

        $this->info('Subscription plans and addons seeded.');

        return self::SUCCESS;
    }
}

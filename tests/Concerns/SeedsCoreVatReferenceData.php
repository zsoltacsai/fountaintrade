<?php

declare(strict_types=1);

namespace Tests\Concerns;

use FountainTrade\Core\Database\Seeders\CountryVatSeeder;

trait SeedsCoreVatReferenceData
{
    protected function seedCoreVatReferenceData(): void
    {
        $this->app->make(CountryVatSeeder::class)->run();
    }
}

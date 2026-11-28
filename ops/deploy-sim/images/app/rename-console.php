<?php

declare(strict_types=1);

use App\Database\Backfill\Backfill;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

if (! class_exists('SimItemsNameBackfill', false)) {
    final class SimItemsNameBackfill extends Backfill
    {
        protected function table(): string
        {
            return 'sim_items';
        }

        protected function pending(Builder $query): void
        {
            $query->whereNull('name');
        }

        protected function copy(Builder $batch): int
        {
            return $batch->update(['name' => DB::raw('title')]);
        }

        protected function batchSize(): int
        {
            return 200;
        }
    }
}

Artisan::command('sim:backfill', function (): void {
    $this->info(sprintf('backfill dispatched for %d tenant(s)', SimItemsNameBackfill::dispatchForTenants()));
});

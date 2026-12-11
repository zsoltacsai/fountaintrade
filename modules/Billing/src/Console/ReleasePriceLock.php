<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use FountainTrade\Billing\Guarantee\PriceLockManager;
use Illuminate\Console\Command;

final class ReleasePriceLock extends Command
{
    public const string NAME = 'ft:billing:price-lock:release';

    protected $signature = self::NAME.' {tenant : The workspace id} {--reason= : Why the lock is released}';

    protected $description = 'Release the price lock of a workspace so it is quoted at the active price version again.';

    public function handle(PriceLockManager $locks): int
    {
        $reason = trim((string) $this->option('reason'));

        if ($reason === '') {
            $this->components->error('A --reason is required.');

            return self::INVALID;
        }

        if (! $locks->release((int) $this->argument('tenant'), null, $reason)) {
            $this->components->warn('The workspace has no active price lock.');

            return self::FAILURE;
        }

        $this->components->info('The price lock was released.');

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use FountainTrade\Billing\Guarantee\PriceLockManager;
use FountainTrade\Billing\Models\PriceLock;
use Illuminate\Console\Command;

final class GrantPriceLock extends Command
{
    public const string NAME = 'ft:billing:price-lock:grant';

    protected $signature = self::NAME.' {tenant : The workspace id} {--currency= : The currency of the locked prices (HUF, EUR)} {--months=12 : How long the lock lasts} {--reason= : Why the lock is granted} {--plan= : The paid plan the lock covers (default: the current plan of the workspace)}';

    protected $description = 'Lock a workspace to the active price version for a number of months.';

    public function handle(PriceLockManager $locks): int
    {
        $currency = strtoupper((string) $this->option('currency'));
        $reason = trim((string) $this->option('reason'));
        $months = (int) $this->option('months');

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1 || $reason === '' || $months < 1) {
            $this->components->error('A three-letter --currency, a --reason and a positive --months are required.');

            return self::INVALID;
        }

        if (! $locks->enabled()) {
            $this->components->warn('The billing.price-guarantee flag is off; the lock is stored but has no effect until it is turned on.');
        }

        $lock = $locks->grant((int) $this->argument('tenant'), $currency, PriceLock::ADMIN, null, $reason, $months, null, $this->planOption());

        if (! $lock instanceof PriceLock) {
            $this->components->error('The workspace has no subscription or there is no active price version.');

            return self::FAILURE;
        }

        $this->components->info(sprintf('Locked to price version %d until %s.', $lock->price_version, $lock->locked_until->toDateString()));

        return self::SUCCESS;
    }

    private function planOption(): ?string
    {
        $plan = trim((string) $this->option('plan'));

        return $plan === '' ? null : $plan;
    }
}

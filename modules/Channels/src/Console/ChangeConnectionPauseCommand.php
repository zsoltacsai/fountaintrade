<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Console\Command;

abstract class ChangeConnectionPauseCommand extends Command
{
    abstract protected function pausing(): bool;

    public function handle(ManagesTenantContext $tenants): int
    {
        $tenantId = (int) $this->argument('tenant');
        $connectionId = (int) $this->argument('connection');
        $pausing = $this->pausing();

        $changed = $tenants->runAs($tenantId, static function () use ($connectionId, $pausing): int {
            return Connection::query()->whereKey($connectionId)
                ->where('status', $pausing ? ConnectionStatus::Active->value : ConnectionStatus::Paused->value)
                ->update($pausing
                    ? ['status' => ConnectionStatus::Paused->value, 'paused_reason' => 'maintenance']
                    : ['status' => ConnectionStatus::Active->value, 'paused_reason' => null]);
        });

        if ($changed === 0) {
            $this->error('The connection was not found or is not in the right state.');

            return self::FAILURE;
        }

        $this->info($pausing ? 'Connection paused.' : 'Connection resumed.');

        return self::SUCCESS;
    }
}

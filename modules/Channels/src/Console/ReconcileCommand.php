<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

use FountainTrade\Channels\Jobs\ReconcileConnection;
use FountainTrade\Channels\Services\ReconcileScheduler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReconcileCommand extends Command
{
    public const string NAME = 'ft:channels:reconcile';

    protected $signature = self::NAME.' {--connection= : Queue the reconcile of one connection regardless of the schedule} {--force : Apply the changes even above the drift limit}';

    protected $description = 'Queue the daily reconcile of the connections that are due, or of one connection.';

    public function handle(ReconcileScheduler $scheduler): int
    {
        $option = $this->option('connection');

        if ($option === null) {
            $this->info('Queued '.$scheduler->dispatchDue().' reconcile run(s).');

            return self::SUCCESS;
        }

        $tenantId = is_string($option) && ctype_digit($option) ? DB::table('channels_connections')->where('id', (int) $option)->value('tenant_id') : null;

        if ($tenantId === null) {
            $this->error('Unknown connection.');

            return self::FAILURE;
        }

        ReconcileConnection::dispatch((int) $tenantId, (int) $option, 'manual', (bool) $this->option('force'));
        $this->info('Queued the reconcile of connection '.$option.'.');

        return self::SUCCESS;
    }
}

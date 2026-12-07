<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Monitoring\SchedulerHeartbeat;
use Illuminate\Console\Command;

final class MonitorHeartbeat extends Command
{
    public const string NAME = 'ft:monitor:heartbeat';

    protected $signature = self::NAME;

    protected $description = 'Record that the scheduler is running (read by /health/metrics)';

    public function handle(SchedulerHeartbeat $heartbeat): int
    {
        $heartbeat->beat();

        return self::SUCCESS;
    }
}

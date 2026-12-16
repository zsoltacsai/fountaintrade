<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Console;

use FountainTrade\Channels\Services\WebhookDiagnostics;
use Illuminate\Console\Command;

final class DoctorCommand extends Command
{
    public const string NAME = 'ft:channels:doctor';

    protected $signature = self::NAME.' {--connection= : Check one connection only}';

    protected $description = 'Report the webhook state of every connection (no store calls, no secrets).';

    public function handle(WebhookDiagnostics $diagnostics): int
    {
        $option = $this->option('connection');
        $rows = $diagnostics->report(is_string($option) && ctype_digit($option) ? (int) $option : null);
        $problems = 0;

        foreach ($rows as $row) {
            $issues = array_filter([
                $row['status'] === 'active' && ! $row['registered'] ? 'webhooks_missing' : null,
                $row['warning'],
                $row['reminder'] ? 'rotation_due' : null,
            ]);
            $problems += $issues === [] ? 0 : 1;

            $this->line(sprintf(
                'tenant=%d connection=%d status=%s registered=%s hooks=%d overlap=%s last_delivery=%s issues=%s',
                $row['tenant_id'],
                $row['connection_id'],
                $row['status'],
                $row['registered'] ? 'yes' : 'no',
                $row['hooks'],
                $row['overlap'] ? 'yes' : 'no',
                $row['last_delivery_at'] ?? '-',
                $issues === [] ? '-' : implode(',', $issues),
            ));
        }

        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }
}

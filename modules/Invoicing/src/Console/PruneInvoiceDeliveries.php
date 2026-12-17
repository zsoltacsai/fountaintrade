<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\ConnectionInterface;

final class PruneInvoiceDeliveries extends Command
{
    public const string NAME = 'ft:invoicing:prune-deliveries';

    private const int CHUNK_SIZE = 1000;

    protected $signature = 'ft:invoicing:prune-deliveries
        {--days= : Retention window in days instead of invoicing.delivery.retention_days}
        {--dry-run : Report the number of rows that would be cleared}';

    protected $description = 'Clear the recipient address and message of invoice deliveries past the retention window; the delivery status and the address blocks stay';

    public function handle(ConfigRepository $config, ConnectionInterface $database): int
    {
        $days = $this->option('days') !== null
            ? (int) $this->option('days')
            : (int) $config->get('invoicing.delivery.retention_days', 730);

        if ($days <= 0) {
            $this->info('Invoice delivery retention is disabled.');

            return self::SUCCESS;
        }

        $now = CarbonImmutable::now();
        $cutoff = $now->subDays($days)->format('Y-m-d H:i:s');
        $pending = static fn () => $database->table('invoicingmail_deliveries')
            ->where('queued_at', '<', $cutoff)
            ->whereNull('recipient_cleared_at');

        if ($this->option('dry-run') === true) {
            $this->info(sprintf(
                'Would clear %d invoice deliveries queued before %s and the detail of %d delivery events; %d address blocks (%d of them older than the cutoff) are kept.',
                $pending()->count(),
                $cutoff,
                $database->table('invoicingmail_events')
                    ->whereNotNull('detail')
                    ->whereIn('delivery_id', $pending()->select('id'))
                    ->count(),
                $database->table('invoicingmail_blocks')->count(),
                $database->table('invoicingmail_blocks')->where('created_at', '<', $cutoff)->count(),
            ));

            return self::SUCCESS;
        }

        $cleared = 0;

        do {
            $ids = $pending()->orderBy('id')->limit(self::CHUNK_SIZE)->pluck('id')->all();

            if ($ids !== []) {
                $cleared += $database->table('invoicingmail_deliveries')->whereIn('id', $ids)->update([
                    'recipient' => null,
                    'recipient_hash' => null,
                    'message' => null,
                    'recipient_cleared_at' => $now->format('Y-m-d H:i:s'),
                ]);
                $database->table('invoicingmail_events')->whereIn('delivery_id', $ids)->update(['detail' => null]);
            }
        } while (count($ids) === self::CHUNK_SIZE);

        $this->info(sprintf(
            'Cleared %d invoice deliveries queued before %s; %d address blocks are kept (they hold only a hash and are removed with the tenant).',
            $cleared,
            $cutoff,
            $database->table('invoicingmail_blocks')->count(),
        ));

        return self::SUCCESS;
    }
}

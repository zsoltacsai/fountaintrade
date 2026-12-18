<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Console;

use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceSync;
use FountainTrade\InvoicingHu\Incoming\IncomingPayloadStore;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;

final class PruneIncomingInvoicesCommand extends Command
{
    public const string NAME = 'ft:invoicing-hu:prune-incoming';

    private const int CHUNK_SIZE = 500;

    protected $signature = self::NAME.'
        {--years= : Retention window in years instead of invoicing-hu.incoming.retention_years}
        {--dry-run : Report the number of invoices that would be deleted}';

    protected $description = 'Delete the incoming invoices fetched from NAV, with their lines, VAT summaries and stored raw XML, once their issue date is past the retention window.';

    public function handle(ConnectionInterface $database, IncomingPayloadStore $payloads): int
    {
        $years = $this->option('years') !== null ? (int) $this->option('years') : (int) config('invoicing-hu.incoming.retention_years', 8);

        if ($years <= 0) {
            $this->components->info('Incoming invoice retention is disabled.');

            return self::SUCCESS;
        }

        $cutoff = IncomingInvoiceSync::today()->subYears($years)->toDateString();
        $expired = static fn () => $database->table('invoicinghu_incoming_invoices')->where('issue_date', '<', $cutoff);

        if ($this->option('dry-run') === true) {
            $this->components->info(sprintf('Would delete %d incoming invoices issued before %s.', $expired()->count(), $cutoff));

            return self::SUCCESS;
        }

        $deleted = 0;

        do {
            $rows = $expired()->orderBy('id')->limit(self::CHUNK_SIZE)->get(['id', 'tenant_id', 'raw_path']);

            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                if (is_string($row->raw_path) && $row->raw_path !== '') {
                    $payloads->forget($row->raw_path);
                }
            }

            foreach ($rows->groupBy('tenant_id') as $tenantId => $tenantRows) {
                $ids = $tenantRows->pluck('id')->all();

                $database->transaction(function () use ($database, $tenantId, $ids): void {
                    $database->table('invoicinghu_incoming_invoice_lines')->where('tenant_id', $tenantId)->whereIn('incoming_invoice_id', $ids)->delete();
                    $database->table('invoicinghu_incoming_vat_summary')->where('tenant_id', $tenantId)->whereIn('incoming_invoice_id', $ids)->delete();
                    $database->table('invoicinghu_incoming_invoices')->where('tenant_id', $tenantId)->whereIn('id', $ids)->delete();
                });
            }

            $deleted += $rows->count();
        } while ($rows->count() === self::CHUNK_SIZE);

        $this->components->info(sprintf('Deleted %d incoming invoices issued before %s.', $deleted, $cutoff));

        return self::SUCCESS;
    }
}

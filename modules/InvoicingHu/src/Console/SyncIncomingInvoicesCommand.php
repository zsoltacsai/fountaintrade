<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceGate;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceSync;
use FountainTrade\InvoicingHu\Incoming\IncomingSyncRefused;
use FountainTrade\InvoicingHu\Jobs\SyncIncomingInvoices;
use Illuminate\Console\Command;
use Throwable;

final class SyncIncomingInvoicesCommand extends Command
{
    public const string NAME = 'ft:invoicing-hu:sync-incoming';

    protected $signature = self::NAME.'
        {--tenant= : Synchronise this tenant right now instead of queueing every enabled tenant}
        {--from= : First issue date (Y-m-d); needs --tenant}
        {--to= : Last issue date (Y-m-d); needs --tenant}';

    protected $description = 'Fetch the incoming invoices of the tenants from NAV Online Számla (all enabled tenants are queued; one tenant runs inline).';

    public function handle(ManagesTenantContext $tenants, IncomingInvoiceGate $gate, IncomingInvoiceSync $sync): int
    {
        $tenant = $this->option('tenant');

        if ($tenant === null) {
            if ($this->option('from') !== null || $this->option('to') !== null) {
                $this->components->error('The --from and --to options need --tenant.');

                return self::INVALID;
            }

            return $this->queueAll($tenants, $gate);
        }

        if (! ctype_digit($tenant)) {
            $this->components->error('The --tenant option must be a tenant identifier.');

            return self::INVALID;
        }

        $range = $this->range();

        if ($range === null) {
            $this->components->error('The --from and --to options must be dates in Y-m-d form.');

            return self::INVALID;
        }

        return $tenants->runAs($tenant, fn (): int => $this->runInline((int) $tenant, $sync, $range[0], $range[1]));
    }

    private function queueAll(ManagesTenantContext $tenants, IncomingInvoiceGate $gate): int
    {
        $queued = 0;

        $tenants->forEachTenant(function (string $tenantId) use ($gate, &$queued): void {
            if ($gate->blocker((int) $tenantId) !== null) {
                return;
            }

            SyncIncomingInvoices::dispatch((int) $tenantId, IncomingInvoiceSync::BY_SCHEDULE);
            $queued++;
        });

        $this->components->info(sprintf('Incoming invoice synchronisations queued: %d.', $queued));

        return self::SUCCESS;
    }

    private function runInline(int $tenantId, IncomingInvoiceSync $sync, ?CarbonImmutable $from, ?CarbonImmutable $to): int
    {
        try {
            $result = $sync->sync($tenantId, IncomingInvoiceSync::BY_COMMAND, $from, $to);
        } catch (IncomingSyncRefused $refused) {
            $this->components->error('The synchronisation was refused: '.$refused->reason.'.');

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->components->error('The synchronisation failed ('.$exception::class.').');

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Windows: %d (failed: %d), new invoices: %d, changed: %d, invoices without details: %d.',
            $result->windows,
            $result->failedWindows,
            $result->stored,
            $result->updated,
            $result->failedInvoices,
        ));

        if ($result->stoppedBecause !== null) {
            $this->components->warn('The run stopped early: '.$result->stoppedBecause.'.');
        }

        return $result->complete() ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}|null
     */
    private function range(): ?array
    {
        $parsed = [];

        foreach (['from', 'to'] as $option) {
            $value = $this->option($option);

            if ($value === null) {
                $parsed[] = null;

                continue;
            }

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1 || strtotime($value) === false) {
                return null;
            }

            $parsed[] = CarbonImmutable::parse($value);
        }

        return [$parsed[0], $parsed[1]];
    }
}

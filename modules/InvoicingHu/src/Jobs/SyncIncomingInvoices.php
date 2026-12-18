<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Jobs;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Queue\QueueName;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceSync;
use FountainTrade\InvoicingHu\Incoming\IncomingSyncRefused;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SyncIncomingInvoices implements ShouldBeUnique, ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 1800;

    /** @var list<int> */
    public array $backoff = [300];

    public function __construct(
        public readonly int $tenantId,
        public readonly string $initiatedBy,
        public readonly ?string $from = null,
        public readonly ?string $to = null,
    ) {
        $this->onQueue(QueueName::Invoicing->value);
    }

    public function tenantId(): int
    {
        return $this->tenantId;
    }

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }

    public function failed(Throwable $exception): void
    {
        Log::error('invoicing_hu.incoming.job_failed', [
            'tenant_id' => $this->tenantId,
            'exception' => $exception::class,
        ]);
    }

    public function handle(IncomingInvoiceSync $sync): void
    {
        try {
            $sync->sync(
                $this->tenantId,
                $this->initiatedBy,
                $this->from === null ? null : CarbonImmutable::parse($this->from),
                $this->to === null ? null : CarbonImmutable::parse($this->to),
            );
        } catch (IncomingSyncRefused $refused) {
            Log::info('invoicing_hu.incoming.job_refused', ['tenant_id' => $this->tenantId, 'reason' => $refused->reason]);
        }
    }
}

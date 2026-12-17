<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Jobs;

use FountainTrade\Core\Contracts\Queue\QueueName;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use FountainTrade\InvoicingOwn\Reporting\TaxReportProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProcessTaxReport implements ShouldBeUnique, ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 120;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly int $tenantId,
        public readonly int $reportId,
    ) {
        $this->onQueue(QueueName::Invoicing->value);
    }

    public function tenantId(): int
    {
        return $this->tenantId;
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->reportId;
    }

    public function failed(Throwable $exception): void
    {
        Log::error('invoicing-own.tax_report.job_failed', [
            'tenant_id' => $this->tenantId,
            'report_id' => $this->reportId,
            'exception' => $exception::class,
        ]);
    }

    public function handle(TaxReportProcessor $processor): void
    {
        $processor->process($this->reportId);
    }
}

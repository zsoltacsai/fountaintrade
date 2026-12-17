<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Jobs;

use FountainTrade\Core\Contracts\Queue\QueueName;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use FountainTrade\InvoicingOwn\Exports\OwnExportBuilder;
use FountainTrade\InvoicingOwn\Models\OwnExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GenerateOwnExport implements ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $exportId,
    ) {
        $this->onQueue(QueueName::Invoicing->value);
    }

    public function tenantId(): int
    {
        return $this->tenantId;
    }

    public function failed(Throwable $exception): void
    {
        Log::error('invoicing-own.export.job_failed', [
            'tenant_id' => $this->tenantId,
            'export_id' => $this->exportId,
            'exception' => $exception::class,
        ]);

        DB::table('invoicing_own_exports')
            ->where('tenant_id', $this->tenantId)
            ->where('id', $this->exportId)
            ->whereIn('status', [OwnExport::QUEUED, OwnExport::RUNNING])
            ->update(['status' => OwnExport::FAILED, 'error_code' => 'job_failed', 'completed_at' => now()]);
    }

    public function handle(OwnExportBuilder $builder): void
    {
        $builder->run($this->exportId);
    }
}

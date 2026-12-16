<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Jobs;

use FountainTrade\Core\Contracts\Queue\QueueName;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class SubmitReceiptData implements ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $submissionId,
    ) {
        $this->onQueue(QueueName::Invoicing->value);
    }

    public function tenantId(): int
    {
        return $this->tenantId;
    }

    public function handle(ReceiptSubmissionRunner $runner): void
    {
        $retryAfter = $runner->run($this->submissionId);

        if ($retryAfter !== null) {
            self::dispatch($this->tenantId, $this->submissionId)->delay($retryAfter);
        }
    }
}

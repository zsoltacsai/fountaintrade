<?php

declare(strict_types=1);

namespace FountainTrade\Core\Jobs;

use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class BuildTenantExport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $requestId,
    ) {}

    public function handle(TenantLifecycle $lifecycle): void
    {
        $lifecycle->buildExport($this->tenantId, $this->requestId);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy\Fixtures;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class SelectedTenantRecordingJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @var list<string|null> */
    public static array $tenantIds = [];

    public function handle(TenantContext $tenants): void
    {
        self::$tenantIds[] = $tenants->currentTenantId();
    }
}

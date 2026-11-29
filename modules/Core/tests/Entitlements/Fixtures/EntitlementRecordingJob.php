<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Entitlements\Fixtures;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class EntitlementRecordingJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @var list<array{tenant_id: string|null, has_loyalty: bool, locations_limit: int|null}> */
    public static array $observations = [];

    /**
     * @return list<array{tenant_id: string|null, has_loyalty: bool, locations_limit: int|null}>
     *
     * @phpstan-impure
     */
    public static function observations(): array
    {
        return self::$observations;
    }

    public function handle(TenantContext $tenants, Entitlements $entitlements): void
    {
        self::$observations[] = [
            'tenant_id' => $tenants->currentTenantId(),
            'has_loyalty' => $entitlements->hasModule('loyalty'),
            'locations_limit' => $entitlements->limit('locations'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;

final readonly class SaleVatDate
{
    public function __construct(private TenantTimezone $timezones) {}

    public function at(int $tenantId, ?CarbonImmutable $moment = null): CarbonImmutable
    {
        $local = ($moment ?? CarbonImmutable::now())->setTimezone($this->timezones->forTenant($tenantId));

        return CarbonImmutable::parse($local->toDateString(), (string) config('app.timezone'));
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Keys;

use FountainTrade\Invoicing\Contracts\Country\OpenTaxReports;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\InvoicingHu\Models\NavTransaction;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class NavProductionWork
{
    private const array OPEN_STATUSES = [NavTransaction::PREPARED, NavTransaction::SENT, NavTransaction::UNKNOWN];

    public function __construct(private Container $container) {}

    public function openForTenant(int $tenantId): int
    {
        return $this->transactions()->where('tenant_id', $tenantId)->count() + $this->openTaxReports($tenantId);
    }

    public function openAnywhere(): int
    {
        return $this->transactions()->count();
    }

    private function openTaxReports(int $tenantId): int
    {
        return $this->container->bound(OpenTaxReports::class)
            ? $this->container->make(OpenTaxReports::class)->countForTenant($tenantId)
            : 0;
    }

    private function transactions(): Builder
    {
        return DB::table('invoicinghu_nav_transactions')
            ->where('environment', NavEnvironment::Production->value)
            ->whereIn('status', self::OPEN_STATUSES);
    }
}

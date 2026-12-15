<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Dashboard\DashboardLists;
use App\Dashboard\Granularity;
use App\Dashboard\SalesDashboard;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class DashboardDataController
{
    public function __construct(
        private SalesDashboard $sales,
        private DashboardLists $lists,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
    ) {}

    public function summary(): JsonResponse
    {
        return $this->respond($this->sales->summary($this->currencyCode()));
    }

    public function series(Request $request): JsonResponse
    {
        $granularity = Granularity::tryFrom((string) $request->query('granularity', Granularity::Day->value));

        abort_if($granularity === null, 422);

        return $this->respond($this->sales->series($granularity, $this->currencyCode()));
    }

    public function lowStock(): JsonResponse
    {
        return $this->respond($this->lists->lowStock());
    }

    public function recentSales(): JsonResponse
    {
        return $this->respond($this->lists->recentSales($this->currencyCode()));
    }

    public function openPurchasing(): JsonResponse
    {
        return $this->respond($this->lists->openPurchasing());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function respond(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'no-store, private');
    }

    private function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        return $tenant?->summary->currencyCode ?? 'HUF';
    }
}

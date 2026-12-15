<?php

declare(strict_types=1);

namespace App\Dashboard;

use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Support\Facades\Gate;

final readonly class DashboardWidgets
{
    public function __construct(private FeatureFlags $features) {}

    public function revenue(): bool
    {
        return Gate::allows('reports.view');
    }

    public function lowStock(): bool
    {
        return Gate::allows('inventory.stock.view');
    }

    public function recentSales(): bool
    {
        return Gate::allows('pos.sales.view');
    }

    public function openPurchasing(): bool
    {
        return $this->features->active('purchasing.orders') && Gate::allows('purchasing.view');
    }

    /**
     * @return array{revenue: bool, low_stock: bool, recent_sales: bool, open_purchasing: bool}
     */
    public function visible(): array
    {
        return [
            'revenue' => $this->revenue(),
            'low_stock' => $this->lowStock(),
            'recent_sales' => $this->recentSales(),
            'open_purchasing' => $this->openPurchasing(),
        ];
    }
}

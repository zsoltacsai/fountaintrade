<?php

declare(strict_types=1);

namespace App\Dashboard;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final readonly class DashboardWidgets
{
    public function __construct(
        private FeatureFlags $features,
        private Entitlements $entitlements,
    ) {}

    public function allows(DashboardWidget $widget): bool
    {
        $feature = $widget->feature();

        try {
            foreach ($widget->modules() as $module) {
                if (! $this->entitlements->hasModule($module)) {
                    return false;
                }
            }
        } catch (MissingTenantContext) {
            return false;
        }

        if ($feature !== null && ! $this->features->active($feature)) {
            return false;
        }

        return Gate::allows($widget->permission());
    }

    public function authorize(DashboardWidget $widget): void
    {
        if (! $this->allows($widget)) {
            throw new AccessDeniedHttpException;
        }
    }

    /**
     * @return array{revenue: bool, low_stock: bool, recent_sales: bool, open_purchasing: bool}
     */
    public function visible(): array
    {
        return [
            'revenue' => $this->allows(DashboardWidget::Revenue),
            'low_stock' => $this->allows(DashboardWidget::LowStock),
            'recent_sales' => $this->allows(DashboardWidget::RecentSales),
            'open_purchasing' => $this->allows(DashboardWidget::OpenPurchasing),
        ];
    }
}

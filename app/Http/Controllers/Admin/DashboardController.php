<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Health\ReadinessProbe;
use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final readonly class DashboardController
{
    public function __invoke(ReadinessProbe $probe): Response
    {
        $statusCounts = Tenant::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $planCounts = DB::table('core_tenant_entitlements')
            ->join('core_plans', 'core_plans.id', '=', 'core_tenant_entitlements.plan_id')
            ->selectRaw('core_plans.slug as plan, count(*) as total')
            ->groupBy('core_plans.slug')
            ->pluck('total', 'plan')
            ->all();

        return Inertia::render('admin/Dashboard', [
            'stats' => [
                'tenants' => [
                    'total' => Tenant::query()->count(),
                    'active' => (int) ($statusCounts[TenantStatus::Active->value] ?? 0),
                    'trial' => (int) ($statusCounts[TenantStatus::Trial->value] ?? 0),
                    'suspended' => (int) ($statusCounts[TenantStatus::Suspended->value] ?? 0),
                ],
                'users' => User::query()->count(),
                'plans' => Plan::query()->count(),
                'plans_used' => array_map(static fn (mixed $count): int => (int) $count, $planCounts),
            ],
            'checks' => $probe->run(),
        ]);
    }
}

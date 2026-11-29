<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Health\ReadinessProbe;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Inertia\Inertia;
use Inertia\Response;

final readonly class DashboardController
{
    public function __invoke(ReadinessProbe $probe, TenantDirectory $directory): Response
    {
        $stats = $directory->stats();

        return Inertia::render('admin/Dashboard', [
            'stats' => [
                'tenants' => [
                    'total' => $stats->total,
                    'active' => $stats->active,
                    'trial' => $stats->trial,
                    'suspended' => $stats->suspended,
                ],
                'users' => $stats->users,
                'plans' => $stats->plans,
                'plans_used' => $stats->planUsage,
            ],
            'checks' => $probe->run(),
        ]);
    }
}

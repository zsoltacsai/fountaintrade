<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Dashboard\DashboardWidgets;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Calendar\NameDays;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController
{
    public function __invoke(NameDays $nameDays, DashboardWidgets $widgets, TenantTimezone $timezones): Response
    {
        $today = CarbonImmutable::now();

        return Inertia::render('Dashboard', [
            'nameDays' => $nameDays->supports(app()->getLocale()) ? $nameDays->forDate($today) : null,
            'widgets' => $widgets->visible(),
            'timezone' => $timezones->current(),
        ]);
    }
}

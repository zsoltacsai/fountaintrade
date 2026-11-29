<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Calendar\NameDays;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController
{
    public function __invoke(NameDays $nameDays): Response
    {
        $today = CarbonImmutable::now();

        return Inertia::render('Dashboard', [
            'nameDays' => $nameDays->supports(app()->getLocale()) ? $nameDays->forDate($today) : null,
        ]);
    }
}

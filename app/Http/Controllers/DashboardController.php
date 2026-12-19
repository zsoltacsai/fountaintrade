<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Dashboard\DashboardWidgets;
use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Calendar\NameDays;
use FountainTrade\Core\Contracts\Onboarding\OnboardingProgress;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController
{
    public function __invoke(Request $request, NameDays $nameDays, DashboardWidgets $widgets, TenantTimezone $timezones, OnboardingProgress $onboarding): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User && $onboarding->claimFirstOffer($user)) {
            return redirect()->route('core.onboarding.index');
        }

        $today = CarbonImmutable::now();

        return Inertia::render('Dashboard', [
            'nameDays' => $nameDays->supports(app()->getLocale()) ? $nameDays->forDate($today) : null,
            'widgets' => $widgets->visible(),
            'timezone' => $timezones->current(),
            'onboarding' => $onboarding->summary(),
        ]);
    }
}

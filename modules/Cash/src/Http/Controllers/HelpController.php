<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Http\Controllers;

use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class HelpController
{
    public function show(): InertiaResponse
    {
        Gate::authorize('cash-management.view');

        return Inertia::render('cash/Help');
    }
}

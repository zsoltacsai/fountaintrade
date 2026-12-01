<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class HelpController
{
    public function show(): InertiaResponse
    {
        Gate::authorize('pos.sales.view');

        return Inertia::render('pos/Help');
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Controllers;

use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class HelpController
{
    public function show(): InertiaResponse
    {
        Gate::authorize('purchasing.view');

        return Inertia::render('purchasing/Help');
    }
}

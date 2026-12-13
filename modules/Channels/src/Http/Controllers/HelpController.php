<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class HelpController
{
    public function show(): InertiaResponse
    {
        Gate::authorize('channels.connections.view');

        return Inertia::render('channels/Help');
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Controllers;

use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class HelpController
{
    public function show(): InertiaResponse
    {
        abort_unless(
            Gate::allows('inventory.locations.view') || Gate::allows('inventory.stock.view'),
            403,
        );

        return Inertia::render('inventory/Help');
    }
}

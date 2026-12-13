<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Contracts\ConnectionDirectory;
use FountainTrade\Channels\Contracts\ConnectionSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class OverviewController
{
    public function __construct(private ConnectionDirectory $connections) {}

    public function show(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('channels.connections.view');

        $payload = ['connections' => array_map(static fn (ConnectionSummary $summary): array => [
            'id' => $summary->id,
            'name' => $summary->name,
            'connector' => $summary->connector,
            'status' => $summary->status->value,
            'mode' => $summary->mode->value,
        ], $this->connections->all())];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('channels/Index', $payload);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Http\Requests\ReconcileRequest;
use FountainTrade\Channels\Services\Reconciler;
use FountainTrade\Channels\Services\SyncFailures;
use FountainTrade\Channels\Services\SyncMonitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class SyncMonitorController
{
    public function __construct(private SyncMonitor $monitor, private SyncFailures $failures, private Reconciler $reconciler) {}

    public function show(Request $request, int $connection): InertiaResponse|JsonResponse
    {
        $overview = $this->monitor->overview($connection);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['data' => $overview])->header('Cache-Control', 'no-store');
        }

        return Inertia::render('channels/sync/Show', [
            'overview' => $overview,
            'failures' => $this->monitor->failures($connection, $request->integer('page', 1), 25),
            'can_manage' => Gate::allows(SyncFailures::MANAGE),
            'reconcile_halted' => $this->reconciler->halted($connection),
        ]);
    }

    public function failures(Request $request, int $connection): JsonResponse
    {
        return response()->json($this->monitor->failures($connection, $request->integer('page', 1), $request->integer('per_page', 25)))->header('Cache-Control', 'no-store');
    }

    public function retry(Request $request, int $connection, int $item): JsonResponse|RedirectResponse
    {
        $retried = $this->failures->retry($connection, $item);

        return $request->inertia() ? back() : response()->json(['retried' => $retried])->header('Cache-Control', 'no-store');
    }

    public function retryAll(Request $request, int $connection): JsonResponse|RedirectResponse
    {
        $retried = $this->failures->retryAll($connection);

        return $request->inertia() ? back() : response()->json(['retried' => $retried])->header('Cache-Control', 'no-store');
    }

    public function reconcile(ReconcileRequest $request, int $connection): JsonResponse|RedirectResponse
    {
        $this->reconciler->request($connection, $request->boolean('confirm'));

        return $request->inertia() ? back() : response()->json(['queued' => true], 202)->header('Cache-Control', 'no-store');
    }

    public function exclude(Request $request, int $connection, int $item): JsonResponse|RedirectResponse
    {
        $this->failures->exclude($connection, $item);

        return $request->inertia() ? back() : response()->json(['excluded' => true])->header('Cache-Control', 'no-store');
    }
}

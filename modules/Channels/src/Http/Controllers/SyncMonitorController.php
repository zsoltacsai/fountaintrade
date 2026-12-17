<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Services\SyncFailures;
use FountainTrade\Channels\Services\SyncMonitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class SyncMonitorController
{
    public function __construct(private SyncMonitor $monitor, private SyncFailures $failures) {}

    public function show(int $connection): JsonResponse
    {
        return response()->json(['data' => $this->monitor->overview($connection)])->header('Cache-Control', 'no-store');
    }

    public function failures(Request $request, int $connection): JsonResponse
    {
        return response()->json($this->monitor->failures($connection, $request->integer('page', 1), $request->integer('per_page', 25)))->header('Cache-Control', 'no-store');
    }

    public function retry(int $connection, int $item): JsonResponse
    {
        return response()->json(['retried' => $this->failures->retry($connection, $item)])->header('Cache-Control', 'no-store');
    }

    public function retryAll(int $connection): JsonResponse
    {
        return response()->json(['retried' => $this->failures->retryAll($connection)])->header('Cache-Control', 'no-store');
    }

    public function exclude(int $connection, int $item): JsonResponse
    {
        $this->failures->exclude($connection, $item);

        return response()->json(['excluded' => true])->header('Cache-Control', 'no-store');
    }
}

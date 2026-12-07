<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Health\ReadinessProbe;
use App\Monitoring\MetricsCollector;
use App\Monitoring\PrometheusFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class HealthController
{
    public function live(): JsonResponse
    {
        return $this->respond(['status' => 'ok'], 200);
    }

    public function ready(ReadinessProbe $probe): JsonResponse
    {
        $results = $probe->run();
        $passed = ! in_array(false, $results, true);

        return $this->respond([
            'status' => $passed ? 'ok' : 'fail',
            'checks' => array_map(static fn (bool $result): string => $result ? 'ok' : 'fail', $results),
        ], $passed ? 200 : 503);
    }

    public function metrics(Request $request, MetricsCollector $collector): JsonResponse|Response
    {
        $metrics = $collector->collect();

        if ($request->query('format') === 'prometheus') {
            return response(PrometheusFormat::render($metrics), 200, ['Content-Type' => 'text/plain; version=0.0.4', 'Cache-Control' => 'no-store']);
        }

        return $this->respond($metrics, 200);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function respond(array $body, int $status): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store']);
    }
}

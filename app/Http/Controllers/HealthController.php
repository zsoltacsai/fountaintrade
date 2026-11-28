<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Health\ReadinessProbe;
use Illuminate\Http\JsonResponse;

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

    /**
     * @param  array<string, mixed>  $body
     */
    private function respond(array $body, int $status): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store']);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Pos\Display\DisplayRelay;
use FountainTrade\Pos\Http\Middleware\AuthenticatePosDisplay;
use FountainTrade\Pos\Http\Requests\PairDisplayRequest;
use FountainTrade\Pos\Http\Requests\PublishDisplayRequest;
use FountainTrade\Pos\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class DisplayApiController
{
    public function __construct(
        private DisplayRelay $relay,
        private FeatureFlags $features,
    ) {}

    public function pairingCode(Request $request): JsonResponse
    {
        $device = $this->currentDevice($request);
        $this->abortUnlessEnabled($device->tenant_id);

        return response()->json([
            'code' => $this->relay->issueCode($device),
            'expires_in_minutes' => DisplayRelay::CODE_MINUTES,
        ]);
    }

    public function publish(PublishDisplayRequest $request): JsonResponse
    {
        $device = $this->currentDevice($request);
        $this->abortUnlessEnabled($device->tenant_id);

        return response()->json(['version' => $this->relay->publish($device, $request->validated())]);
    }

    public function pair(PairDisplayRequest $request): JsonResponse
    {
        $code = (string) $request->validated('code');
        $pending = $this->relay->peek($code);

        if ($pending !== null) {
            $this->abortUnlessEnabled($pending['tenant']);
        }

        $paired = $this->relay->pair($code);

        if ($paired === null) {
            return response()->json(['code' => 'invalid_code', 'message' => 'The display code is invalid or expired.'], 422)
                ->header('Cache-Control', 'no-store');
        }

        return response()->json(['token' => $paired['token']], 201)->header('Cache-Control', 'no-store');
    }

    public function state(Request $request): JsonResponse|Response
    {
        $session = $request->attributes->get('pos.display');
        abort_unless(is_array($session), 401);

        $stored = $this->relay->read((int) $session['tenant'], (int) $session['device']);
        $known = (int) $request->query('version', 0);

        if ($stored === null || $stored['version'] <= $known) {
            return response()->noContent();
        }

        return response()->json($stored);
    }

    private function currentDevice(Request $request): Device
    {
        $device = $request->attributes->get('pos.device');

        abort_unless($device instanceof Device, 401);

        return $device;
    }

    private function abortUnlessEnabled(int $tenantId): void
    {
        abort_unless($this->features->active(AuthenticatePosDisplay::FLAG, new FeatureContext($tenantId)), 404);
    }
}

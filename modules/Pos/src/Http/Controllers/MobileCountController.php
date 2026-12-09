<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Inventory\Contracts\StockTakeLineData;
use FountainTrade\Pos\Counting\MobileCount;
use FountainTrade\Pos\Http\Requests\SubmitCountsRequest;
use FountainTrade\Pos\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class MobileCountController
{
    public function __construct(
        private MobileCount $counting,
        private FeatureFlags $features,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $device = $this->currentDevice($request);
        $stockTake = $this->counting->openFor($device);

        return response()->json([
            'stock_take' => $stockTake === null ? null : [
                'id' => $stockTake->id,
                'note' => $stockTake->note,
                'opened_at' => $stockTake->openedAt->toIso8601String(),
                'counted' => array_map(static fn (StockTakeLineData $line): array => [
                    'product_id' => $line->productId,
                    'quantity' => $line->countedQuantity,
                ], $stockTake->lines),
            ],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function submit(SubmitCountsRequest $request): JsonResponse
    {
        $device = $this->currentDevice($request);

        /** @var list<array{product_id: int, quantity: string}> $counts */
        $counts = array_map(
            static fn (array $count): array => ['product_id' => (int) $count['product_id'], 'quantity' => (string) $count['quantity']],
            $request->validated('counts'),
        );

        $outcome = $this->counting->submit($device, (int) $request->validated('stock_take_id'), $counts);

        return response()->json($outcome + ['server_time' => now()->toIso8601String()], $outcome['status'] === 'ok' ? 200 : 409);
    }

    private function currentDevice(Request $request): Device
    {
        $device = $request->attributes->get('pos.device');

        abort_unless($device instanceof Device, 401);
        abort_unless($this->features->active(MobileCount::FLAG, new FeatureContext($device->tenant_id)), 404);

        return $device;
    }
}

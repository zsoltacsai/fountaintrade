<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Pos\Http\Middleware\AuthenticatePosDevice;
use FountainTrade\Pos\Http\Requests\PairDeviceRequest;
use FountainTrade\Pos\Http\Requests\StoreOfflineReturnRequest;
use FountainTrade\Pos\Http\Requests\StoreOfflineSaleRequest;
use FountainTrade\Pos\Http\Requests\TerminalCatalogRequest;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Models\OfflineConflict;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleReturn;
use FountainTrade\Pos\Offline\DeviceRegistry;
use FountainTrade\Pos\Offline\OfflineSynchronizer;
use FountainTrade\Pos\Offline\SyncOutcome;
use FountainTrade\Pos\Offline\SyncResult;
use FountainTrade\Pos\Offline\TerminalCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class DeviceApiController
{
    public function __construct(
        private DeviceRegistry $devices,
        private OfflineSynchronizer $sync,
        private FeatureFlags $features,
        private TerminalCatalog $catalog,
    ) {}

    public function pair(PairDeviceRequest $request): JsonResponse
    {
        $code = (string) $request->validated('code');
        $candidate = $this->devices->findByCode($code);

        if ($candidate !== null && ! $this->features->active(AuthenticatePosDevice::FLAG, new FeatureContext($candidate->tenant_id))) {
            abort(404);
        }

        $paired = $this->devices->pair($code);

        if ($paired === null) {
            return response()->json(['code' => 'invalid_code', 'message' => 'The pairing code is invalid or expired.'], 422);
        }

        [$device, $token] = $paired;

        return response()->json([
            'token' => $token,
            'device' => $this->device($device),
            'server_time' => now()->toIso8601String(),
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function ping(Request $request): JsonResponse
    {
        $device = $this->currentDevice($request);

        return response()->json([
            'device' => $this->device($device),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function catalog(TerminalCatalogRequest $request): JsonResponse
    {
        $updatedAfter = $request->validated('updated_after');
        $afterId = $request->validated('after_id');
        $limit = $request->validated('limit');

        try {
            $page = $this->catalog->page(
                $this->currentDevice($request),
                is_string($updatedAfter) ? CarbonImmutable::parse($updatedAfter) : null,
                is_numeric($afterId) ? (int) $afterId : null,
                is_numeric($limit) ? (int) $limit : TerminalCatalog::PAGE_SIZE,
            );
        } catch (CatalogUnavailable) {
            return response()->json(['code' => 'catalog_not_entitled', 'message' => 'The catalog module is not available for this workspace.'], 403)->header('Cache-Control', 'no-store');
        }

        return response()->json($page);
    }

    public function storeSale(StoreOfflineSaleRequest $request): JsonResponse
    {
        return $this->respond($this->sync->sale($this->currentDevice($request), $this->payload($request)));
    }

    public function storeReturn(StoreOfflineReturnRequest $request): JsonResponse
    {
        return $this->respond($this->sync->saleReturn($this->currentDevice($request), $this->payload($request)));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(FormRequest $request): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        return $validated;
    }

    private function respond(SyncResult $result): JsonResponse
    {
        $body = [
            'status' => $result->outcome->value,
            'server_time' => now()->toIso8601String(),
        ];

        if ($result->conflict instanceof OfflineConflict) {
            return response()->json([...$body, 'conflict' => [
                'id' => $result->conflict->id,
                'reason' => $result->conflict->reason->value,
                'resolution' => $result->conflict->status->value,
                'kind' => $result->conflict->kind->value,
                'client_uuid' => $result->conflict->client_uuid,
            ]], 202);
        }

        $status = $result->outcome === SyncOutcome::Created ? 201 : 200;

        if ($result->sale instanceof Sale) {
            return response()->json([...$body, 'sale' => [
                'id' => $result->sale->id,
                'client_uuid' => $result->sale->client_uuid,
                'receipt_number' => $result->sale->receipt_number,
                'gross_total' => $result->sale->gross_total,
                'rounding_total' => $result->sale->rounding_total,
                'paid_total' => $result->sale->paid_total,
                'change_total' => $result->sale->change_total,
                'completed_at' => $result->sale->completed_at->toIso8601String(),
                'flags' => $result->sale->offline_flags ?? [],
            ]], $status);
        }

        $return = $result->saleReturn;

        if (! $return instanceof SaleReturn) {
            return response()->json($body, 500);
        }

        return response()->json([...$body, 'return' => [
            'id' => $return->id,
            'client_uuid' => $return->client_uuid,
            'sale_id' => $return->sale_id,
            'receipt_number' => $return->receipt_number,
            'gross_total' => $return->gross_total,
            'rounding_total' => $return->rounding_total,
            'returned_at' => $return->returned_at->toIso8601String(),
            'flags' => $return->offline_flags ?? [],
        ]], $status);
    }

    private function currentDevice(Request $request): Device
    {
        $device = $request->attributes->get('pos.device');

        abort_unless($device instanceof Device, 401);

        return $device;
    }

    /**
     * @return array<string, mixed>
     */
    private function device(Device $device): array
    {
        return [
            'id' => $device->id,
            'number' => $device->device_number,
            'name' => $device->name,
            'location_id' => $device->location_id,
            'receipt_prefix' => $device->receiptPrefix(),
            'last_receipt_serial' => $device->last_receipt_serial,
            'window_hours' => OfflineSynchronizer::WINDOW_HOURS,
        ];
    }
}

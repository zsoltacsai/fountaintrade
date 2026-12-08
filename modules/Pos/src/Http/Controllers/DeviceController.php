<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use App\Models\User;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Pos\Http\Requests\StoreDeviceRequest;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Offline\DeviceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class DeviceController
{
    public function __construct(
        private DeviceRegistry $devices,
        private LocationDirectory $locations,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('pos.devices.manage');

        return response()->json([
            'devices' => Device::query()->orderBy('device_number')->get()->map(fn (Device $device): array => $this->serialize($device))->all(),
        ]);
    }

    public function store(StoreDeviceRequest $request): JsonResponse
    {
        Gate::authorize('pos.devices.manage');

        $location = $this->locations->find((int) $request->validated('location_id'));

        if ($location === null || ! $location->active) {
            return response()->json(['message' => 'The location is unknown or inactive.', 'errors' => ['location_id' => ['invalid']]], 422);
        }

        [$device, $code] = $this->devices->register((string) $request->validated('name'), $location->id, $this->actorId($request));

        return response()->json([
            'device' => $this->serialize($device),
            'pairing_code' => $code,
            'pairing_expires_in_minutes' => DeviceRegistry::PAIRING_MINUTES,
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function pairingCode(Request $request, int $device): JsonResponse
    {
        Gate::authorize('pos.devices.manage');

        $model = Device::query()->findOrFail($device);

        return response()->json([
            'device' => $this->serialize($model),
            'pairing_code' => $this->devices->newPairingCode($model, $this->actorId($request)),
            'pairing_expires_in_minutes' => DeviceRegistry::PAIRING_MINUTES,
        ])->header('Cache-Control', 'no-store');
    }

    public function revoke(Request $request, int $device): JsonResponse
    {
        Gate::authorize('pos.devices.manage');

        $model = Device::query()->findOrFail($device);
        $this->devices->revoke($model, $this->actorId($request));

        return response()->json(['device' => $this->serialize($model->refresh())]);
    }

    private function actorId(Request $request): ?int
    {
        $user = $request->user();

        return $user instanceof User ? $user->id : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Device $device): array
    {
        return [
            'id' => $device->id,
            'number' => $device->device_number,
            'name' => $device->name,
            'location_id' => $device->location_id,
            'status' => $device->status(),
            'receipt_prefix' => $device->receiptPrefix(),
            'last_contact_at' => $device->last_contact_at?->toIso8601String(),
            'last_receipt_serial' => $device->last_receipt_serial,
            'paired_at' => $device->paired_at?->toIso8601String(),
            'revoked_at' => $device->revoked_at?->toIso8601String(),
        ];
    }
}

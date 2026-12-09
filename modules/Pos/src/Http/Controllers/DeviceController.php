<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use App\Models\User;
use FountainTrade\Inventory\Contracts\LocationData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Pos\Http\Requests\StoreDeviceRequest;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Offline\DeviceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class DeviceController
{
    public function __construct(
        private DeviceRegistry $devices,
        private LocationDirectory $locations,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('pos.devices.manage');

        $names = $this->locationNames();
        $devices = Device::query()
            ->orderBy('device_number')
            ->get()
            ->map(fn (Device $device): array => $this->serialize($device, $names))
            ->all();

        if ($this->wantsJson($request)) {
            return response()->json(['devices' => $devices]);
        }

        return Inertia::render('pos/Devices', [
            'devices' => $devices,
            'locations' => array_values(array_map(
                static fn (LocationData $location): array => ['id' => $location->id, 'name' => $location->name, 'code' => $location->code],
                array_filter($this->locations->all(), static fn (LocationData $location): bool => $location->active),
            )),
            'pairing' => $request->session()->get('pos_pairing'),
        ]);
    }

    public function store(StoreDeviceRequest $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('pos.devices.manage');

        $location = $this->locations->find((int) $request->validated('location_id'));

        if ($location === null || ! $location->active) {
            if (! $this->wantsJson($request)) {
                throw ValidationException::withMessages(['location_id' => __('pos::pos.devices.invalid_location')]);
            }

            return response()->json(['message' => 'The location is unknown or inactive.', 'errors' => ['location_id' => ['invalid']]], 422);
        }

        [$device, $code] = $this->devices->register((string) $request->validated('name'), $location->id, $this->actorId($request));

        if (! $this->wantsJson($request)) {
            return $this->redirectWithPairing($request, $device, $code, 'pos::pos.devices.created');
        }

        return response()->json([
            'device' => $this->serialize($device),
            'pairing_code' => $code,
            'pairing_expires_in_minutes' => DeviceRegistry::PAIRING_MINUTES,
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function pairingCode(Request $request, int $device): JsonResponse|RedirectResponse
    {
        Gate::authorize('pos.devices.manage');

        $model = Device::query()->findOrFail($device);
        $code = $this->devices->newPairingCode($model, $this->actorId($request));

        if (! $this->wantsJson($request)) {
            return $this->redirectWithPairing($request, $model, $code, 'pos::pos.devices.code_issued');
        }

        return response()->json([
            'device' => $this->serialize($model),
            'pairing_code' => $code,
            'pairing_expires_in_minutes' => DeviceRegistry::PAIRING_MINUTES,
        ])->header('Cache-Control', 'no-store');
    }

    public function revoke(Request $request, int $device): JsonResponse|RedirectResponse
    {
        Gate::authorize('pos.devices.manage');

        $model = Device::query()->findOrFail($device);
        $this->devices->revoke($model, $this->actorId($request));

        if (! $this->wantsJson($request)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('pos::pos.devices.revoked', ['name' => $model->name])]);

            return redirect()->route('pos.devices.index');
        }

        return response()->json(['device' => $this->serialize($model->refresh())]);
    }

    private function wantsJson(Request $request): bool
    {
        return $request->wantsJson() && ! $request->inertia();
    }

    private function redirectWithPairing(Request $request, Device $device, string $code, string $messageKey): RedirectResponse
    {
        $request->session()->flash('pos_pairing', [
            'device_id' => $device->id,
            'device_name' => $device->name,
            'code' => $code,
            'expires_in_minutes' => DeviceRegistry::PAIRING_MINUTES,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($messageKey, ['name' => $device->name])]);

        return redirect()->route('pos.devices.index');
    }

    /**
     * @return array<int, string>
     */
    private function locationNames(): array
    {
        $names = [];

        foreach ($this->locations->all() as $location) {
            $names[$location->id] = $location->name;
        }

        return $names;
    }

    private function actorId(Request $request): ?int
    {
        $user = $request->user();

        return $user instanceof User ? $user->id : null;
    }

    /**
     * @param  array<int, string>  $locationNames
     * @return array<string, mixed>
     */
    private function serialize(Device $device, array $locationNames = []): array
    {
        return [
            'id' => $device->id,
            'number' => $device->device_number,
            'name' => $device->name,
            'location_id' => $device->location_id,
            'location_name' => $locationNames[$device->location_id] ?? null,
            'status' => $device->status(),
            'receipt_prefix' => $device->receiptPrefix(),
            'last_contact_at' => $device->last_contact_at?->toIso8601String(),
            'last_receipt_serial' => $device->last_receipt_serial,
            'paired_at' => $device->paired_at?->toIso8601String(),
            'revoked_at' => $device->revoked_at?->toIso8601String(),
        ];
    }
}

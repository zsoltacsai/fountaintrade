<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Controllers;

use FountainTrade\Inventory\Contracts\LocationData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Manufacturing\Http\Requests\UpdateSettingsRequest;
use FountainTrade\Manufacturing\Settings\ManufacturingMode;
use FountainTrade\Manufacturing\Settings\ManufacturingSettingsData;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class SettingsController
{
    public function __construct(private SettingsStore $settings, private LocationDirectory $locations) {}

    public function edit(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.settings.manage');

        $current = $this->settings->current();
        $payload = [
            'settings' => [
                'mode' => $current->mode->value,
                'default_location_id' => $current->defaultLocationId,
                'over_completion_basis_points' => $current->overCompletionBasisPoints,
                'labor_rate_per_hour' => $current->laborRatePerHour,
                'overhead_rate_per_hour' => $current->overheadRatePerHour,
                'allow_negative_stock' => $current->allowNegativeStock,
            ],
            'modes' => array_map(
                static fn (ManufacturingMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
                ManufacturingMode::cases(),
            ),
            'locations' => array_values(array_map(
                static fn (LocationData $location): array => ['id' => $location->id, 'name' => $location->name],
                array_filter($this->locations->all(), static fn (LocationData $location): bool => $location->active),
            )),
            'max_over_completion_basis_points' => UpdateSettingsRequest::MAX_OVER_COMPLETION_BASIS_POINTS,
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('manufacturing/Settings', $payload);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('manufacturing.settings.manage');

        $locationId = $request->integer('default_location_id') ?: null;

        if ($locationId !== null) {
            $location = $this->locations->find($locationId);

            if ($location === null || ! $location->active) {
                throw ValidationException::withMessages([
                    'default_location_id' => __('manufacturing::manufacturing.settings.errors.location'),
                ]);
            }
        }

        $saved = $this->settings->update(new ManufacturingSettingsData(
            mode: ManufacturingMode::from($request->string('mode')->toString()),
            defaultLocationId: $locationId,
            overCompletionBasisPoints: $request->integer('over_completion_basis_points'),
            laborRatePerHour: $request->has('labor_rate_per_hour') ? $request->integer('labor_rate_per_hour') : $this->settings->current()->laborRatePerHour,
            overheadRatePerHour: $request->has('overhead_rate_per_hour') ? $request->integer('overhead_rate_per_hour') : $this->settings->current()->overheadRatePerHour,
            allowNegativeStock: $request->has('allow_negative_stock') ? $request->boolean('allow_negative_stock') : $this->settings->current()->allowNegativeStock,
        ), $request->user()?->id);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['settings' => [
                'mode' => $saved->mode->value,
                'default_location_id' => $saved->defaultLocationId,
                'over_completion_basis_points' => $saved->overCompletionBasisPoints,
                'labor_rate_per_hour' => $saved->laborRatePerHour,
                'overhead_rate_per_hour' => $saved->overheadRatePerHour,
                'allow_negative_stock' => $saved->allowNegativeStock,
            ]]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('manufacturing::manufacturing.settings.saved')]);

        return redirect()->route('manufacturing.settings.edit');
    }
}

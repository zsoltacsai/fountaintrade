<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Settings;

use FountainTrade\Manufacturing\Events\ManufacturingSettingsChanged;
use FountainTrade\Manufacturing\Models\ManufacturingSetting;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SettingsStore
{
    public function current(): ManufacturingSettingsData
    {
        return ManufacturingSetting::query()->first()?->toData() ?? ManufacturingSettingsData::defaults();
    }

    public function update(ManufacturingSettingsData $data, ?int $actorId): ManufacturingSettingsData
    {
        Gate::authorize('manufacturing.settings.manage');

        try {
            $setting = $this->save($data, $actorId);
        } catch (UniqueConstraintViolationException) {
            $setting = $this->save($data, $actorId);
        }

        event(new ManufacturingSettingsChanged(
            tenantId: $setting->tenant_id,
            settingsId: $setting->id,
            mode: $data->mode->value,
            defaultLocationId: $data->defaultLocationId,
            overCompletionBasisPoints: $data->overCompletionBasisPoints,
            laborRatePerHour: $data->laborRatePerHour,
            overheadRatePerHour: $data->overheadRatePerHour,
            allowNegativeStock: $data->allowNegativeStock,
            actorId: $actorId,
            occurredAt: now()->toImmutable(),
        ));

        return $setting->toData();
    }

    private function save(ManufacturingSettingsData $data, ?int $actorId): ManufacturingSetting
    {
        return DB::transaction(function () use ($data, $actorId): ManufacturingSetting {
            $setting = ManufacturingSetting::query()->lockForUpdate()->first() ?? new ManufacturingSetting;
            $setting->fill([
                'mode' => $data->mode,
                'default_location_id' => $data->defaultLocationId,
                'over_completion_basis_points' => $data->overCompletionBasisPoints,
                'labor_rate_per_hour' => $data->laborRatePerHour,
                'overhead_rate_per_hour' => $data->overheadRatePerHour,
                'allow_negative_stock' => $data->allowNegativeStock,
                'actor_id' => $actorId,
            ]);
            $setting->save();

            return $setting;
        });
    }
}

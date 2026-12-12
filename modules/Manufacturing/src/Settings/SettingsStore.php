<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Settings;

use FountainTrade\Manufacturing\Events\ManufacturingSettingsChanged;
use FountainTrade\Manufacturing\Models\ManufacturingSetting;

final class SettingsStore
{
    public function current(): ManufacturingSettingsData
    {
        return ManufacturingSetting::query()->first()?->toData() ?? ManufacturingSettingsData::defaults();
    }

    public function update(ManufacturingSettingsData $data, ?int $actorId): ManufacturingSettingsData
    {
        $setting = ManufacturingSetting::query()->first() ?? new ManufacturingSetting;
        $setting->fill([
            'mode' => $data->mode,
            'default_location_id' => $data->defaultLocationId,
            'over_completion_basis_points' => $data->overCompletionBasisPoints,
            'labor_rate_per_hour' => $data->laborRatePerHour,
            'overhead_rate_per_hour' => $data->overheadRatePerHour,
            'actor_id' => $actorId,
        ]);
        $setting->save();

        event(new ManufacturingSettingsChanged(
            tenantId: $setting->tenant_id,
            settingsId: $setting->id,
            mode: $data->mode->value,
            defaultLocationId: $data->defaultLocationId,
            overCompletionBasisPoints: $data->overCompletionBasisPoints,
            laborRatePerHour: $data->laborRatePerHour,
            overheadRatePerHour: $data->overheadRatePerHour,
            actorId: $actorId,
            occurredAt: now()->toImmutable(),
        ));

        return $setting->toData();
    }
}

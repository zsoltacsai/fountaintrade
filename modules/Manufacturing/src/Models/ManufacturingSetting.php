<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Manufacturing\Settings\ManufacturingMode;
use FountainTrade\Manufacturing\Settings\ManufacturingSettingsData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property ManufacturingMode $mode
 * @property int|null $default_location_id
 * @property int $over_completion_basis_points
 * @property int|null $actor_id
 */
#[Fillable(['mode', 'default_location_id', 'over_completion_basis_points', 'actor_id'])]
final class ManufacturingSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_settings';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => ManufacturingMode::class,
            'default_location_id' => 'integer',
            'over_completion_basis_points' => 'integer',
        ];
    }

    public function toData(): ManufacturingSettingsData
    {
        return new ManufacturingSettingsData($this->mode, $this->default_location_id, $this->over_completion_basis_points);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $bom_id
 * @property int $line_no
 * @property string $name
 * @property int $planned_minutes
 */
#[Fillable(['bom_id', 'line_no', 'name', 'planned_minutes'])]
final class BomOperation extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_bom_operations';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['bom_id' => 'integer', 'line_no' => 'integer', 'planned_minutes' => 'integer'];
    }
}

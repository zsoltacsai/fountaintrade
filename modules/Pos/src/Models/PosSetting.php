<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $key
 * @property string $value
 */
#[Fillable(['key', 'value'])]
final class PosSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'pos_settings';
}

<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $kind
 * @property string $operation_key
 * @property string $fingerprint
 * @property int|null $result_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['kind', 'operation_key', 'fingerprint', 'result_id'])]
final class Operation extends Model
{
    use BelongsToTenant;

    protected $table = 'inventory_operations';
}

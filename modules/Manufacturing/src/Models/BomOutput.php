<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Manufacturing\Contracts\BomOutputData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $bom_id
 * @property int $product_id
 * @property string $quantity
 * @property int $cost_share_basis_points
 */
#[Fillable(['bom_id', 'product_id', 'quantity', 'cost_share_basis_points'])]
final class BomOutput extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_bom_outputs';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bom_id' => 'integer',
            'product_id' => 'integer',
            'quantity' => 'decimal:3',
            'cost_share_basis_points' => 'integer',
        ];
    }

    public function toData(): BomOutputData
    {
        return new BomOutputData($this->product_id, $this->quantity, $this->cost_share_basis_points);
    }
}

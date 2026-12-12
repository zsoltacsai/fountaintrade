<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Manufacturing\Contracts\BomLineData;
use FountainTrade\Manufacturing\Contracts\BomSubstituteData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $bom_id
 * @property int $line_no
 * @property int $component_product_id
 * @property string $quantity
 * @property int $loss_basis_points
 * @property string|null $note
 */
#[Fillable(['bom_id', 'line_no', 'component_product_id', 'quantity', 'loss_basis_points', 'note'])]
final class BomLine extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_bom_lines';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'component_product_id' => 'integer',
            'quantity' => 'decimal:3',
            'loss_basis_points' => 'integer',
        ];
    }

    /**
     * @return HasMany<BomLineSubstitute, $this>
     */
    public function substitutes(): HasMany
    {
        return $this->hasMany(BomLineSubstitute::class, 'bom_line_id')->orderBy('priority');
    }

    public function toData(): BomLineData
    {
        return new BomLineData(
            id: $this->id,
            lineNo: $this->line_no,
            componentProductId: $this->component_product_id,
            quantity: $this->quantity,
            lossBasisPoints: $this->loss_basis_points,
            note: $this->note,
            substitutes: array_values($this->substitutes->map(static fn (BomLineSubstitute $substitute): BomSubstituteData => $substitute->toData())->all()),
        );
    }
}

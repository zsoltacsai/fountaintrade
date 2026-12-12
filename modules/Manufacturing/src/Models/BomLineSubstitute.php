<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Manufacturing\Contracts\BomSubstituteData;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $bom_line_id
 * @property int $substitute_product_id
 * @property string $ratio
 * @property int $priority
 */
#[Fillable(['bom_line_id', 'substitute_product_id', 'ratio', 'priority'])]
final class BomLineSubstitute extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_bom_line_substitutes';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'substitute_product_id' => 'integer',
            'ratio' => 'decimal:4',
            'priority' => 'integer',
        ];
    }

    public function toData(): BomSubstituteData
    {
        return new BomSubstituteData($this->substitute_product_id, $this->ratio, $this->priority);
    }
}

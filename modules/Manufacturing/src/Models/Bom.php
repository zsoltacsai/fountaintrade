<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Manufacturing\Contracts\BomData;
use FountainTrade\Manufacturing\Contracts\BomFulfilment;
use FountainTrade\Manufacturing\Contracts\BomLineData;
use FountainTrade\Manufacturing\Contracts\BomOutputData;
use FountainTrade\Manufacturing\Contracts\BomStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $product_id
 * @property int $version
 * @property BomStatus $status
 * @property string|null $name
 * @property string $output_quantity
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_to
 * @property BomFulfilment $fulfilment
 * @property string|null $note
 * @property int|null $labor_minutes
 * @property int|null $labor_cost_fixed
 * @property int|null $overhead_cost_fixed
 * @property int|null $actor_id
 * @property int|null $import_run_id
 * @property Carbon|null $activated_at
 * @property Carbon|null $archived_at
 */
#[Fillable(['product_id', 'version', 'status', 'name', 'output_quantity', 'valid_from', 'valid_to', 'fulfilment', 'note', 'labor_minutes', 'labor_cost_fixed', 'overhead_cost_fixed', 'actor_id', 'import_run_id', 'activated_at', 'archived_at'])]
final class Bom extends Model
{
    use BelongsToTenant;

    protected $table = 'manufacturing_boms';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'version' => 'integer',
            'status' => BomStatus::class,
            'output_quantity' => 'decimal:3',
            'valid_from' => 'date',
            'valid_to' => 'date',
            'fulfilment' => BomFulfilment::class,
            'labor_minutes' => 'integer',
            'labor_cost_fixed' => 'integer',
            'overhead_cost_fixed' => 'integer',
            'import_run_id' => 'integer',
            'activated_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<BomLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(BomLine::class, 'bom_id')->orderBy('line_no');
    }

    /**
     * @return HasMany<BomOutput, $this>
     */
    public function outputs(): HasMany
    {
        return $this->hasMany(BomOutput::class, 'bom_id')->orderBy('id');
    }

    public function toData(): BomData
    {
        $this->loadMissing('lines.substitutes', 'outputs');

        return new BomData(
            id: $this->id,
            tenantId: $this->tenant_id,
            productId: $this->product_id,
            version: $this->version,
            status: $this->status,
            name: $this->name,
            outputQuantity: $this->output_quantity,
            validFrom: $this->valid_from?->toDateString(),
            validTo: $this->valid_to?->toDateString(),
            fulfilment: $this->fulfilment,
            note: $this->note,
            lines: array_values($this->lines->map(static fn (BomLine $line): BomLineData => $line->toData())->all()),
            outputs: array_values($this->outputs->map(static fn (BomOutput $output): BomOutputData => $output->toData())->all()),
            laborMinutes: $this->labor_minutes,
            laborCostFixed: $this->labor_cost_fixed,
            overheadCostFixed: $this->overhead_cost_fixed,
        );
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Manufacturing\Contracts\BomData;
use FountainTrade\Manufacturing\Contracts\BomDirectory;
use FountainTrade\Manufacturing\Contracts\BomStatus;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomLine;
use FountainTrade\Manufacturing\Models\BomLineSubstitute;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\TenantClock;

final readonly class EloquentBomDirectory implements BomDirectory
{
    private const string FLAG = 'manufacturing.boms';

    public function __construct(private ModuleGate $gate, private TenantClock $clock) {}

    public function activeFor(int $productId, ?CarbonImmutable $on = null): ?BomData
    {
        if (! $this->gate->enabled(self::FLAG)) {
            return null;
        }

        $day = ($on ?? $this->clock->today())->toDateString();

        return Bom::query()
            ->where('product_id', $productId)
            ->where('status', BomStatus::Active->value)
            ->whereDate('valid_from', '<=', $day)
            ->where(static fn ($query) => $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $day))
            ->orderByDesc('valid_from')
            ->orderByDesc('version')
            ->with('lines.substitutes', 'outputs')
            ->first()
            ?->toData();
    }

    public function find(int $id): ?BomData
    {
        if (! $this->gate->enabled(self::FLAG)) {
            return null;
        }

        return Bom::query()->with('lines.substitutes', 'outputs')->find($id)?->toData();
    }

    public function whereUsed(int $componentProductId): array
    {
        if (! $this->gate->enabled(self::FLAG)) {
            return [];
        }

        $viaLine = BomLine::query()->where('component_product_id', $componentProductId)->pluck('bom_id');
        $viaSubstitute = BomLineSubstitute::query()
            ->where('substitute_product_id', $componentProductId)
            ->join('manufacturing_bom_lines', static function ($join): void {
                $join->on('manufacturing_bom_lines.id', '=', 'manufacturing_bom_line_substitutes.bom_line_id')
                    ->on('manufacturing_bom_lines.tenant_id', '=', 'manufacturing_bom_line_substitutes.tenant_id');
            })
            ->pluck('manufacturing_bom_lines.bom_id');

        return array_values(Bom::query()
            ->whereIn('id', $viaLine->merge($viaSubstitute)->unique()->values())
            ->whereIn('status', [BomStatus::Active->value, BomStatus::Draft->value])
            ->with('lines.substitutes', 'outputs')
            ->orderBy('product_id')
            ->orderByDesc('version')
            ->get()
            ->map(static fn (Bom $bom): BomData => $bom->toData())
            ->all());
    }
}

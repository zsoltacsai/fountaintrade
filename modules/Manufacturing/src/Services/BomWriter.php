<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Manufacturing\Contracts\BomStatus;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Events\BomChanged;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomLine;
use FountainTrade\Manufacturing\Models\BomLineSubstitute;
use FountainTrade\Manufacturing\Models\BomOperation;
use FountainTrade\Manufacturing\Models\BomOutput;
use FountainTrade\Manufacturing\Support\BomGraph;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use FountainTrade\Manufacturing\Support\TenantClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class BomWriter
{
    private const int MAX_LINES = 200;

    private const int MAX_SUBSTITUTES = 10;

    private const int MAX_LOSS_BASIS_POINTS = 9999;

    private const int MAX_OUTPUTS = 20;

    private const string FLAG = 'manufacturing.boms';

    private const int MAX_GRAPH_EDGES = 50_000;

    private const string ACTIVATION_LOCK_PREFIX = 'manufacturing.bom-activation.';

    private const int ACTIVATION_LOCK_WAIT_SECONDS = 3;

    public function __construct(private ProductCatalog $products, private ModuleGate $gate, private TenantClock $clock) {}

    public function create(BomInput $input, ?int $actorId, ?int $importRunId = null): Bom
    {
        Gate::authorize('manufacturing.boms.manage');

        $this->gate->assert(self::FLAG);
        $this->validate($input);

        try {
            return DB::transaction(function () use ($input, $actorId, $importRunId): Bom {
                $siblings = Bom::query()->where('product_id', $input->productId)->lockForUpdate()->get();

                if ($siblings->contains(static fn (Bom $existing): bool => $existing->status === BomStatus::Draft)) {
                    throw InvalidProduction::draftExists();
                }

                $bom = new Bom;
                $bom->fill(['product_id' => $input->productId, 'version' => (int) $siblings->max('version') + 1, 'status' => BomStatus::Draft, 'actor_id' => $actorId, 'import_run_id' => $importRunId]);
                $this->fillHeader($bom, $input);
                $bom->save();
                $this->writeLines($bom, $input);
                $this->announce('created', $bom, $actorId);

                return $bom->load('lines.substitutes', 'outputs');
            });
        } catch (UniqueConstraintViolationException) {
            throw InvalidProduction::draftExists();
        }
    }

    public function update(Bom $bom, BomInput $input, ?int $actorId): Bom
    {
        Gate::authorize('manufacturing.boms.manage');

        $this->gate->assert(self::FLAG);

        return DB::transaction(function () use ($bom, $input, $actorId): Bom {
            $locked = Bom::query()->whereKey($bom->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== BomStatus::Draft) {
                throw InvalidProduction::bomNotEditable();
            }

            if ($input->productId !== $locked->product_id) {
                throw InvalidProduction::invalidLine();
            }

            $this->validate($input);
            $locked->fill(['actor_id' => $actorId]);
            $this->fillHeader($locked, $input);
            $locked->save();
            BomLine::query()->where('bom_id', $locked->id)->delete();
            BomOutput::query()->where('bom_id', $locked->id)->delete();
            $this->writeLines($locked, $input);
            $this->announce('updated', $locked, $actorId);

            return $locked->load('lines.substitutes', 'outputs');
        });
    }

    public function appendLine(Bom $bom, BomLineInput $line, ?int $actorId): BomLine
    {
        Gate::authorize('manufacturing.boms.manage');

        $this->gate->assert(self::FLAG);

        return DB::transaction(function () use ($bom, $line, $actorId): BomLine {
            $locked = Bom::query()->whereKey($bom->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== BomStatus::Draft) {
                throw InvalidProduction::bomNotEditable();
            }

            $existing = BomLine::query()->where('bom_id', $locked->id)->get();

            if ($existing->count() >= self::MAX_LINES || Quantity::toMillis($line->quantity) <= 0 || $line->lossBasisPoints < 0 || $line->lossBasisPoints > self::MAX_LOSS_BASIS_POINTS) {
                throw InvalidProduction::invalidLine();
            }

            if ($line->componentProductId === $locked->product_id) {
                throw InvalidProduction::selfComponent();
            }

            if ($existing->contains(static fn (BomLine $current): bool => $current->component_product_id === $line->componentProductId)) {
                throw InvalidProduction::duplicateComponent((string) $line->componentProductId);
            }

            $this->assertUsable([$locked->product_id, $line->componentProductId]);
            $created = BomLine::query()->create([
                'bom_id' => $locked->id,
                'line_no' => (int) $existing->max('line_no') + 1,
                'component_product_id' => $line->componentProductId,
                'quantity' => Quantity::fromMillis(Quantity::toMillis($line->quantity)),
                'loss_basis_points' => $line->lossBasisPoints,
                'note' => $this->text($line->note, 500),
            ]);
            $this->announce('updated', $locked, $actorId);

            return $created;
        });
    }

    public function removeLine(Bom $bom, int $lineId, bool $deleteWhenEmpty, ?int $actorId): bool
    {
        Gate::authorize('manufacturing.boms.manage');

        $this->gate->assert(self::FLAG);

        return DB::transaction(function () use ($bom, $lineId, $deleteWhenEmpty, $actorId): bool {
            $locked = Bom::query()->whereKey($bom->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== BomStatus::Draft) {
                throw InvalidProduction::bomNotEditable();
            }

            BomLine::query()->where('bom_id', $locked->id)->whereKey($lineId)->delete();

            if ($deleteWhenEmpty && ! BomLine::query()->where('bom_id', $locked->id)->exists()) {
                $this->announce('deleted', $locked, $actorId);
                $locked->delete();

                return true;
            }

            $this->announce('updated', $locked, $actorId);

            return false;
        });
    }

    public function newVersion(Bom $source, ?int $actorId): Bom
    {
        Gate::authorize('manufacturing.boms.manage');

        $this->gate->assert(self::FLAG);

        try {
            return $this->createVersion($source, $actorId);
        } catch (UniqueConstraintViolationException) {
            throw InvalidProduction::draftExists();
        }
    }

    private function createVersion(Bom $source, ?int $actorId): Bom
    {
        return DB::transaction(function () use ($source, $actorId): Bom {
            $siblings = Bom::query()->where('product_id', $source->product_id)->lockForUpdate()->get();

            if ($siblings->contains(static fn (Bom $bom): bool => $bom->status === BomStatus::Draft)) {
                throw InvalidProduction::draftExists();
            }

            if ($source->status === BomStatus::Draft) {
                throw InvalidProduction::invalidTransition();
            }

            $source->loadMissing('lines.substitutes', 'outputs');
            $bom = new Bom;
            $bom->fill([
                'product_id' => $source->product_id,
                'version' => (int) $siblings->max('version') + 1,
                'status' => BomStatus::Draft,
                'name' => $source->name,
                'output_quantity' => $source->output_quantity,
                'fulfilment' => $source->fulfilment,
                'note' => $source->note,
                'labor_minutes' => $source->labor_minutes,
                'labor_cost_fixed' => $source->labor_cost_fixed,
                'overhead_cost_fixed' => $source->overhead_cost_fixed,
                'actor_id' => $actorId,
            ]);
            $bom->save();

            foreach ($source->lines as $line) {
                $copy = BomLine::query()->create([
                    'bom_id' => $bom->id,
                    'line_no' => $line->line_no,
                    'component_product_id' => $line->component_product_id,
                    'quantity' => $line->quantity,
                    'loss_basis_points' => $line->loss_basis_points,
                    'note' => $line->note,
                ]);

                foreach ($line->substitutes as $substitute) {
                    BomLineSubstitute::query()->create([
                        'bom_line_id' => $copy->id,
                        'substitute_product_id' => $substitute->substitute_product_id,
                        'ratio' => $substitute->ratio,
                        'priority' => $substitute->priority,
                    ]);
                }
            }

            foreach ($source->outputs as $output) {
                BomOutput::query()->create([
                    'bom_id' => $bom->id,
                    'product_id' => $output->product_id,
                    'quantity' => $output->quantity,
                    'cost_share_basis_points' => $output->cost_share_basis_points,
                ]);
            }

            foreach (BomOperation::query()->where('bom_id', $source->id)->orderBy('line_no')->get() as $operation) {
                BomOperation::query()->create(['bom_id' => $bom->id, 'line_no' => $operation->line_no, 'name' => $operation->name, 'planned_minutes' => $operation->planned_minutes]);
            }

            $this->announce('created', $bom, $actorId);

            return $bom->load('lines.substitutes', 'outputs');
        });
    }

    public function activate(Bom $bom, ?int $actorId): Bom
    {
        Gate::authorize('manufacturing.boms.manage');

        $this->gate->assert(self::FLAG);

        return $this->withActivationLock($bom->tenant_id, fn (): Bom => DB::transaction(function () use ($bom, $actorId): Bom {
            $siblings = Bom::query()->where('product_id', $bom->product_id)->lockForUpdate()->get();
            $current = $siblings->firstWhere('id', $bom->id);

            if ($current === null || $current->status !== BomStatus::Draft) {
                throw InvalidProduction::invalidTransition();
            }

            $current->load('lines.substitutes', 'outputs');

            if ($current->lines->isEmpty()) {
                throw InvalidProduction::emptyBom();
            }

            $this->assertProductsUsable($current);
            $this->assertNoCycle($current);

            $from = $current->valid_from !== null ? CarbonImmutable::parse($current->valid_from) : $this->clock->today();

            if ($current->valid_to !== null && $current->valid_to->lt($from)) {
                throw InvalidProduction::invalidValidity();
            }

            foreach ($siblings as $sibling) {
                if ($sibling->id === $current->id || $sibling->status !== BomStatus::Active) {
                    continue;
                }

                if ($sibling->valid_from !== null && $sibling->valid_from->gte($from)) {
                    throw InvalidProduction::validityOverlap();
                }

                if ($sibling->valid_to === null || $sibling->valid_to->gte($from)) {
                    $sibling->setAttribute('valid_to', $from->subDay());
                    $sibling->save();
                }
            }

            $current->setAttribute('valid_from', $from);
            $current->status = BomStatus::Active;
            $current->setAttribute('activated_at', now());
            $current->actor_id = $actorId;
            $current->save();
            $this->announce('activated', $current, $actorId);

            return $current;
        }));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withActivationLock(int $tenantId, callable $callback): mixed
    {
        $name = self::ACTIVATION_LOCK_PREFIX.$tenantId;
        $acquired = DB::selectOne('SELECT GET_LOCK(?, ?) AS acquired', [$name, self::ACTIVATION_LOCK_WAIT_SECONDS]);

        if ((int) ($acquired->acquired ?? 0) !== 1) {
            throw InvalidProduction::invalidTransition();
        }

        try {
            return $callback();
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }

    public function archive(Bom $bom, ?int $actorId): Bom
    {
        Gate::authorize('manufacturing.boms.manage');

        $this->gate->assert(self::FLAG);

        return DB::transaction(function () use ($bom, $actorId): Bom {
            $current = Bom::query()->whereKey($bom->id)->lockForUpdate()->firstOrFail();

            if ($current->status !== BomStatus::Active) {
                throw InvalidProduction::invalidTransition();
            }

            $current->status = BomStatus::Archived;
            $current->setAttribute('archived_at', now());
            $current->actor_id = $actorId;
            $current->save();
            $this->announce('archived', $current, $actorId);

            return $current;
        });
    }

    public function delete(Bom $bom, ?int $actorId): void
    {
        Gate::authorize('manufacturing.boms.manage');

        $this->gate->assert(self::FLAG);

        DB::transaction(function () use ($bom, $actorId): void {
            $current = Bom::query()->whereKey($bom->id)->lockForUpdate()->firstOrFail();

            if ($current->status !== BomStatus::Draft) {
                throw InvalidProduction::bomNotEditable();
            }

            $this->announce('deleted', $current, $actorId);
            $current->delete();
        });
    }

    private function validate(BomInput $input): void
    {
        $output = Quantity::toMillis($input->outputQuantity);

        if ($output <= 0) {
            throw InvalidProduction::invalidQuantity($input->outputQuantity);
        }

        if ($input->lines === [] || count($input->lines) > self::MAX_LINES) {
            throw InvalidProduction::invalidLine();
        }

        $from = $this->date($input->validFrom);
        $to = $this->date($input->validTo);

        if ($from !== null && $to !== null && $to < $from) {
            throw InvalidProduction::invalidValidity();
        }

        $ids = [$input->productId];
        $seen = [];

        foreach ($input->lines as $line) {
            if (Quantity::toMillis($line->quantity) <= 0 || $line->lossBasisPoints < 0 || $line->lossBasisPoints > self::MAX_LOSS_BASIS_POINTS) {
                throw InvalidProduction::invalidLine();
            }

            if ($line->componentProductId === $input->productId) {
                throw InvalidProduction::selfComponent();
            }

            if (isset($seen[$line->componentProductId])) {
                throw InvalidProduction::duplicateComponent((string) $line->componentProductId);
            }

            $seen[$line->componentProductId] = true;
            $ids[] = $line->componentProductId;

            if (count($line->substitutes) > self::MAX_SUBSTITUTES) {
                throw InvalidProduction::invalidLine();
            }

            $substituteSeen = [];

            foreach ($line->substitutes as $substitute) {
                if ($substitute->productId === $input->productId || $substitute->productId === $line->componentProductId || isset($substituteSeen[$substitute->productId])) {
                    throw InvalidProduction::invalidLine();
                }

                if (Quantity::ratioToTenThousandths($substitute->ratio) <= 0) {
                    throw InvalidProduction::invalidLine();
                }

                $substituteSeen[$substitute->productId] = true;
                $ids[] = $substitute->productId;
            }
        }

        $outputSeen = [];

        if (count($input->outputs) > self::MAX_OUTPUTS) {
            throw InvalidProduction::invalidLine();
        }

        foreach ($input->outputs as $output) {
            if ($output->productId === $input->productId || isset($outputSeen[$output->productId]) || Quantity::toMillis($output->quantity) <= 0 || $output->costShareBasisPoints < 0) {
                throw InvalidProduction::invalidLine();
            }

            $outputSeen[$output->productId] = true;
            $ids[] = $output->productId;
        }

        if (array_sum(array_map(static fn (BomOutputInput $output): int => $output->costShareBasisPoints, $input->outputs)) > 10_000) {
            throw InvalidProduction::invalidLine();
        }

        $found = $this->assertUsable($ids);

        foreach ($input->lines as $line) {
            $this->assertSameUnit($found, $line->componentProductId, array_map(static fn (BomSubstituteInput $substitute): int => $substitute->productId, $line->substitutes));
        }
    }

    /**
     * @param  array<int, ProductData>  $found
     * @param  list<int>  $substituteIds
     */
    private function assertSameUnit(array $found, int $componentId, array $substituteIds): void
    {
        $component = $found[$componentId] ?? null;

        foreach ($substituteIds as $substituteId) {
            $substitute = $found[$substituteId] ?? null;

            if ($component !== null && $substitute !== null && $this->unit($component) !== $this->unit($substitute)) {
                throw InvalidProduction::substituteUnitMismatch($component->sku, $substitute->sku);
            }
        }
    }

    private function unit(ProductData $product): string
    {
        return mb_strtolower(trim((string) $product->unit));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, ProductData>
     */
    private function assertUsable(array $ids): array
    {
        $found = $this->products->findMany(array_values(array_unique($ids)));

        foreach (array_unique($ids) as $id) {
            $product = $found[$id] ?? null;

            if (! $product instanceof ProductData) {
                throw InvalidProduction::unknownProduct((string) $id);
            }

            if ($product->archived) {
                throw InvalidProduction::inactiveProduct($product->sku);
            }
        }

        return $found;
    }

    private function assertProductsUsable(Bom $bom): void
    {
        $ids = [$bom->product_id];

        foreach ($bom->lines as $line) {
            $ids[] = $line->component_product_id;

            foreach ($line->substitutes as $substitute) {
                $ids[] = $substitute->substitute_product_id;
            }
        }

        foreach ($bom->outputs as $output) {
            $ids[] = $output->product_id;
        }

        $found = $this->assertUsable($ids);

        foreach ($bom->lines as $line) {
            $this->assertSameUnit($found, $line->component_product_id, array_values(array_map(static fn (BomLineSubstitute $substitute): int => $substitute->substitute_product_id, $line->substitutes->all())));
        }
    }

    private function assertNoCycle(Bom $bom): void
    {
        $edges = [];
        $count = 0;

        foreach (DB::table('manufacturing_bom_lines as l')
            ->join('manufacturing_boms as b', static function ($join): void {
                $join->on('b.id', '=', 'l.bom_id')->on('b.tenant_id', '=', 'l.tenant_id');
            })
            ->where('l.tenant_id', $bom->tenant_id)
            ->where('b.status', BomStatus::Active->value)
            ->where('b.id', '!=', $bom->id)
            ->limit(self::MAX_GRAPH_EDGES + 1)
            ->get(['b.product_id as owner', 'l.component_product_id as component']) as $edge) {
            $edges[(int) $edge->owner][] = (int) $edge->component;
            $count++;
        }

        if ($count > self::MAX_GRAPH_EDGES) {
            throw InvalidProduction::bomGraphTooLarge();
        }

        foreach (DB::table('manufacturing_bom_line_substitutes as s')
            ->join('manufacturing_bom_lines as l', static function ($join): void {
                $join->on('l.id', '=', 's.bom_line_id')->on('l.tenant_id', '=', 's.tenant_id');
            })
            ->join('manufacturing_boms as b', static function ($join): void {
                $join->on('b.id', '=', 'l.bom_id')->on('b.tenant_id', '=', 'l.tenant_id');
            })
            ->where('s.tenant_id', $bom->tenant_id)
            ->where('b.status', BomStatus::Active->value)
            ->where('b.id', '!=', $bom->id)
            ->limit(self::MAX_GRAPH_EDGES + 1)
            ->get(['b.product_id as owner', 's.substitute_product_id as component']) as $edge) {
            $edges[(int) $edge->owner][] = (int) $edge->component;
            $count++;
        }

        if ($count > self::MAX_GRAPH_EDGES) {
            throw InvalidProduction::bomGraphTooLarge();
        }

        $components = [];

        foreach ($bom->lines as $line) {
            $components[] = $line->component_product_id;

            foreach ($line->substitutes as $substitute) {
                $components[] = $substitute->substitute_product_id;
            }
        }

        $components = array_values(array_unique($components));

        if (BomGraph::createsCycle($edges, $bom->product_id, $components)) {
            throw InvalidProduction::bomCycle();
        }

        $edges[$bom->product_id] = array_values(array_unique([...($edges[$bom->product_id] ?? []), ...$components]));

        if (BomGraph::depth($edges) > BomGraph::MAX_DEPTH) {
            throw InvalidProduction::bomTooDeep();
        }
    }

    private function fillHeader(Bom $bom, BomInput $input): void
    {
        $bom->name = $this->text($input->name, 255);
        $bom->note = $this->text($input->note, 500);
        $bom->output_quantity = Quantity::fromMillis(Quantity::toMillis($input->outputQuantity));
        $bom->fulfilment = $input->fulfilment;

        if ($input->costsProvided) {
            $bom->labor_minutes = $input->laborMinutes;
            $bom->labor_cost_fixed = $input->laborCostFixed;
            $bom->overhead_cost_fixed = $input->overheadCostFixed;
        }

        $bom->setAttribute('valid_from', $this->date($input->validFrom));
        $bom->setAttribute('valid_to', $this->date($input->validTo));
    }

    private function writeLines(Bom $bom, BomInput $input): void
    {
        foreach ($input->outputs as $output) {
            BomOutput::query()->create([
                'bom_id' => $bom->id,
                'product_id' => $output->productId,
                'quantity' => Quantity::fromMillis(Quantity::toMillis($output->quantity)),
                'cost_share_basis_points' => $output->costShareBasisPoints,
            ]);
        }

        foreach ($input->lines as $index => $line) {
            $row = BomLine::query()->create([
                'bom_id' => $bom->id,
                'line_no' => $index + 1,
                'component_product_id' => $line->componentProductId,
                'quantity' => Quantity::fromMillis(Quantity::toMillis($line->quantity)),
                'loss_basis_points' => $line->lossBasisPoints,
                'note' => $this->text($line->note, 500),
            ]);

            foreach ($line->substitutes as $position => $substitute) {
                BomLineSubstitute::query()->create([
                    'bom_line_id' => $row->id,
                    'substitute_product_id' => $substitute->productId,
                    'ratio' => Quantity::ratioFromTenThousandths(Quantity::ratioToTenThousandths($substitute->ratio)),
                    'priority' => $position + 1,
                ]);
            }
        }
    }

    private function announce(string $action, Bom $bom, ?int $actorId): void
    {
        $event = new BomChanged($action, $bom->tenant_id, $bom->id, $bom->product_id, $bom->version, $actorId, now()->toImmutable());

        DB::connection()->afterCommit(static function () use ($event): void {
            event($event);
        });
    }

    private function text(?string $value, int $max): ?string
    {
        $trimmed = $value === null ? null : trim($value);

        return $trimmed === null || $trimmed === '' ? null : mb_substr($trimmed, 0, $max);
    }

    private function date(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));

        if ($date === false || $date->format('Y-m-d') !== trim($value)) {
            throw InvalidProduction::invalidValidity();
        }

        return $date->format('Y-m-d');
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Concurrency;

use App\Models\User;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ParallelProcessTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithManufacturingTenants;

    private int $tenantId;

    private User $owner;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('The parallel process tests need a MariaDB or MySQL server.');
        }

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('The parallel process tests need proc_open.');
        }

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        $setting = DB::selectOne('SELECT @@innodb_snapshot_isolation AS enabled');
        $this->assertNotNull($setting, 'The innodb_snapshot_isolation variable must exist.');
        $this->assertSame(1, (int) $setting->enabled, 'The parallel tests must run with snapshot isolation enabled.');

        foreach (['manufacturing.boms', 'manufacturing.orders'] as $flag) {
            $this->enableFeature($flag);
        }

        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->locationId = $this->createLocation($this->tenantId);

        foreach (['BREAD' => 'finished_good', 'FLOUR' => 'raw_material'] as $sku => $type) {
            $this->createProduct($this->tenantId, $sku, $type);
        }
    }

    protected function tearDown(): void
    {
        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_the_same_operation_key_from_three_processes_books_exactly_once(): void
    {
        $this->stock('FLOUR', '10');
        $order = $this->releasedOrder('10');

        $results = $this->race(array_fill(0, 3, ['complete', ['order_id' => $order, 'key' => 'parallel-key-0001', 'good' => '4']]));

        $this->assertSame(['ok', 'ok', 'ok'], array_column($results, 'status'));
        $this->assertCount(1, array_unique(array_column($results, 'completion_id')));
        $this->assertSame(1, DB::table('manufacturing_completions')->count());
        $this->assertSame('4.000', $this->level('BREAD'));
        $this->assertSame('6.000', $this->level('FLOUR'));
        $this->assertSame(2, DB::table('inventory_stock_movements')->where('source_type', 'manufacturing.completion')->count());
    }

    public function test_two_completions_never_consume_the_same_component_twice(): void
    {
        $this->stock('FLOUR', '5');
        $order = $this->releasedOrder('10');

        $results = $this->race([
            ['complete', ['order_id' => $order, 'key' => 'parallel-key-a001', 'good' => '4']],
            ['complete', ['order_id' => $order, 'key' => 'parallel-key-b001', 'good' => '4']],
        ]);

        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['ok', 'refused'], $statuses);
        $this->assertSame('insufficient_components', $this->refusal($results));
        $this->assertSame(1, DB::table('manufacturing_completions')->count());
        $this->assertSame('4.000', $this->level('BREAD'));
        $this->assertSame('1.000', $this->level('FLOUR'));
    }

    public function test_two_completions_cannot_together_exceed_the_planned_quantity(): void
    {
        $this->stock('FLOUR', '50');
        $order = $this->releasedOrder('10');

        $results = $this->race([
            ['complete', ['order_id' => $order, 'key' => 'parallel-key-a002', 'good' => '6']],
            ['complete', ['order_id' => $order, 'key' => 'parallel-key-b002', 'good' => '6']],
        ]);

        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['ok', 'refused'], $statuses);
        $this->assertSame('over_completion', $this->refusal($results));
        $this->assertSame('6.000', (string) DB::table('manufacturing_orders')->where('id', $order)->value('completed_quantity'));
        $this->assertSame('6.000', $this->level('BREAD'));
        $this->assertSame('44.000', $this->level('FLOUR'));
    }

    public function test_two_reversals_of_the_same_completion_reverse_it_once(): void
    {
        $this->stock('FLOUR', '10');
        $order = $this->releasedOrder('10');
        $completion = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.complete', $order), ['operation_key' => 'parallel-seed-0001', 'good_quantity' => '4'])->assertCreated()->json('completion.id');

        $results = $this->race([
            ['reverse', ['order_id' => $order, 'completion_id' => $completion, 'key' => 'parallel-rev-a0001']],
            ['reverse', ['order_id' => $order, 'completion_id' => $completion, 'key' => 'parallel-rev-b0001']],
        ]);

        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['ok', 'refused'], $statuses);
        $this->assertSame('already_reversed', $this->refusal($results));
        $this->assertSame(1, DB::table('manufacturing_completions')->where('type', 'reversal')->count());
        $this->assertSame('0.000', $this->level('BREAD'));
        $this->assertSame('10.000', $this->level('FLOUR'));
    }

    public function test_with_negative_stock_allowed_two_completions_both_book_and_the_stock_ends_exactly_negative(): void
    {
        $this->allowNegativeStock();
        $this->stock('FLOUR', '5');
        $order = $this->releasedOrder('10');

        $results = $this->race([
            ['complete', ['order_id' => $order, 'key' => 'parallel-neg-a001', 'good' => '4']],
            ['complete', ['order_id' => $order, 'key' => 'parallel-neg-b001', 'good' => '4']],
        ]);

        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $this->assertSame(2, DB::table('manufacturing_completions')->count());
        $this->assertSame('-3.000', $this->level('FLOUR'));
        $this->assertSame('8.000', $this->level('BREAD'));
        $this->assertSame(1, DB::table('inventory_stock_movements')->where('reason', 'production_consumption')->where('resulted_negative', true)->count());
        $this->assertSame(2, DB::table('inventory_stock_movements')->where('reason', 'production_consumption')->count());
    }

    public function test_with_negative_stock_allowed_the_same_operation_key_from_three_processes_books_once(): void
    {
        $this->allowNegativeStock();
        $this->stock('FLOUR', '5');
        $order = $this->releasedOrder('10');

        $results = $this->race(array_fill(0, 3, ['complete', ['order_id' => $order, 'key' => 'parallel-neg-key-01', 'good' => '8']]));

        $this->assertSame(['ok', 'ok', 'ok'], array_column($results, 'status'));
        $this->assertCount(1, array_unique(array_column($results, 'completion_id')));
        $this->assertSame(1, DB::table('manufacturing_completions')->count());
        $this->assertSame('-3.000', $this->level('FLOUR'));
        $this->assertSame('8.000', $this->level('BREAD'));
    }

    public function test_with_negative_stock_allowed_two_reversals_still_reverse_once(): void
    {
        $this->allowNegativeStock();
        $this->stock('FLOUR', '2');
        $order = $this->releasedOrder('10');
        $completion = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.complete', $order), ['operation_key' => 'parallel-neg-seed1', 'good_quantity' => '4'])->assertCreated()->json('completion.id');
        $this->assertSame('-2.000', $this->level('FLOUR'));

        $results = $this->race([
            ['reverse', ['order_id' => $order, 'completion_id' => $completion, 'key' => 'parallel-neg-rev-a1']],
            ['reverse', ['order_id' => $order, 'completion_id' => $completion, 'key' => 'parallel-neg-rev-b1']],
        ]);

        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['ok', 'refused'], $statuses);
        $this->assertSame('already_reversed', $this->refusal($results));
        $this->assertSame('2.000', $this->level('FLOUR'));
        $this->assertSame('0.000', $this->level('BREAD'));
    }

    public function test_with_negative_stock_switched_off_the_race_still_refuses_the_second_completion(): void
    {
        $this->allowNegativeStock(false);
        $this->stock('FLOUR', '5');
        $order = $this->releasedOrder('10');

        $results = $this->race([
            ['complete', ['order_id' => $order, 'key' => 'parallel-off-a001', 'good' => '4']],
            ['complete', ['order_id' => $order, 'key' => 'parallel-off-b001', 'good' => '4']],
        ]);

        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['ok', 'refused'], $statuses);
        $this->assertSame('insufficient_components', $this->refusal($results));
        $this->assertSame('1.000', $this->level('FLOUR'));
    }

    public function test_two_activations_that_would_close_a_cycle_activate_only_one_bom(): void
    {
        $this->createProduct($this->tenantId, 'DOUGH', 'finished_good');
        $bread = $this->draftBom('BREAD', 'DOUGH');
        $dough = $this->draftBom('DOUGH', 'BREAD');

        $results = $this->race([['activate', ['bom_id' => $bread]], ['activate', ['bom_id' => $dough]]]);

        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['ok', 'refused'], $statuses);
        $this->assertSame('bom_cycle', $this->refusal($results));
        $this->assertSame(1, DB::table('manufacturing_boms')->where('status', 'active')->count());
    }

    /**
     * @param  list<array{0: string, 1: array<string, mixed>}>  $jobs
     * @return list<array<string, mixed>>
     */
    private function race(array $jobs): array
    {
        $gate = tempnam(sys_get_temp_dir(), 'mfg-gate-');
        $this->assertIsString($gate);
        unlink($gate);

        $processes = [];

        foreach ($jobs as [$action, $payload]) {
            $processes[] = $this->start($gate, $action, $payload);
        }

        foreach ($processes as $process) {
            $this->assertSame("ready\n", fgets($process['pipes'][1]));
        }

        touch($gate);
        $results = [];

        foreach ($processes as $process) {
            $finished = $this->finish($process);
            $this->assertSame(0, $finished['exit'], 'A worker failed: '.$finished['error']);
            $decoded = json_decode(trim($finished['output']), true, flags: JSON_THROW_ON_ERROR);
            $this->assertIsArray($decoded);
            $results[] = $decoded;
        }

        @unlink($gate);

        return $results;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{handle: resource, pipes: array<int, resource>}
     */
    private function start(string $gate, string $action, array $payload): array
    {
        $handle = proc_open(
            [PHP_BINARY, __DIR__.'/../Support/manufacturing_worker.php', (string) $this->tenantId, (string) $this->owner->id, $gate, $action, json_encode($payload, JSON_THROW_ON_ERROR)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['APP_ENV' => 'testing']),
        );
        $this->assertIsResource($handle);

        return ['handle' => $handle, 'pipes' => $pipes];
    }

    /**
     * @param  array{handle: resource, pipes: array<int, resource>}  $process
     * @return array{exit: int, output: string, error: string}
     */
    private function finish(array $process): array
    {
        $output = (string) stream_get_contents($process['pipes'][1]);
        $error = (string) stream_get_contents($process['pipes'][2]);
        fclose($process['pipes'][1]);
        fclose($process['pipes'][2]);

        return ['exit' => proc_close($process['handle']), 'output' => $output, 'error' => $error];
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function refusal(array $results): string
    {
        foreach ($results as $result) {
            if ($result['status'] === 'refused') {
                return (string) $result['reason'];
            }
        }

        return '';
    }

    private function allowNegativeStock(bool $allow = true): void
    {
        $this->actingAs($this->owner)->putJson(route('manufacturing.settings.update'), ['mode' => 'simple', 'over_completion_basis_points' => 0, 'allow_negative_stock' => $allow])->assertOk();
    }

    private function level(string $sku): ?string
    {
        $value = DB::table('inventory_stock_levels')
            ->where('product_id', DB::table('catalog_products')->where('sku', $sku)->value('id'))
            ->where('location_id', $this->locationId)
            ->value('quantity');

        return $value === null ? null : (string) $value;
    }

    private function stock(string $sku, string $quantity): void
    {
        $this->app->make(StockLedger::class)->record(new StockMovementInput(locationId: $this->locationId, productId: (int) DB::table('catalog_products')->where('sku', $sku)->value('id'), quantity: $quantity, reason: StockMovementReason::Receipt));
    }

    private function releasedOrder(string $quantity): int
    {
        $bom = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1']]]))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bom))->assertOk();
        $id = (int) $this->actingAs($this->owner)->postJson(route('manufacturing.orders.store'), ['product_sku' => 'BREAD', 'location_id' => $this->locationId, 'planned_quantity' => $quantity])->assertCreated()->json('order.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.orders.release', $id))->assertOk();

        return $id;
    }

    private function draftBom(string $product, string $component): int
    {
        return (int) $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload($product, ['lines' => [['component_sku' => $component, 'quantity' => '1']]]))->assertCreated()->json('bom.id');
    }
}

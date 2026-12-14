<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ImportBomsFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private const array MAPPING = ['output_sku' => 0, 'output_quantity' => 1, 'component_sku' => 2, 'quantity' => 3, 'loss_percent' => 4];

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        Storage::fake((string) config('import.disk'));

        foreach (['import.boms', 'import.undo', 'manufacturing.boms'] as $flag) {
            $this->enableFeature($flag);
        }

        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager, 'premium');

        foreach (['BREAD', 'ROLL', 'FLOUR', 'WATER'] as $sku) {
            DB::table('catalog_products')->insert([
                'tenant_id' => $this->tenantId,
                'sku' => $sku,
                'name' => 'Product '.$sku,
                'type' => in_array($sku, ['BREAD', 'ROLL'], true) ? 'finished_good' : 'raw_material',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actAsTenant($this->tenantId);
    }

    public function test_the_bill_of_materials_import_runs_from_the_upload_to_the_result_and_can_be_undone(): void
    {
        $csv = implode("\n", [
            'Output;Batch;Component;Quantity;Loss',
            'BREAD;1;FLOUR;2,5;4.5',
            'BREAD;1;WATER;1;',
            'ROLL;10;FLOUR;3;',
        ])."\n";

        $index = $this->actingAs($this->user)->getJson(route('import.index'))->assertOk();
        $this->assertContains('boms', array_column($index->json('targets'), 'key'));

        $run = $this->validated($csv);
        $this->assertSame(3, $run->rows_created);
        $this->assertSame(0, $run->rows_failed);

        $this->actingAs($this->user)->postJson(route('import.runs.dry-run', ['run' => $run->id]))->assertOk();
        $this->assertSame(0, DB::table('manufacturing_boms')->count());

        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('completed', $run->status->value);
        $this->assertSame(3, $run->rows_created + $run->rows_updated);
        $this->assertSame(2, DB::table('manufacturing_boms')->where('status', 'draft')->count());
        $this->assertSame(3, DB::table('manufacturing_bom_lines')->count());
        $this->assertSame($run->id, (int) DB::table('manufacturing_boms')->value('import_run_id'));
        $this->assertSame(['10.000'], [(string) DB::table('manufacturing_boms')->join('catalog_products', 'catalog_products.id', '=', 'manufacturing_boms.product_id')->where('catalog_products.sku', 'ROLL')->value('output_quantity')]);

        $this->actingAs($this->user)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertOk();

        $this->assertSame('reverted', $run->refresh()->status->value);
        $this->assertSame(0, DB::table('manufacturing_boms')->count());
        $this->assertSame(0, DB::table('manufacturing_bom_lines')->count());
    }

    public function test_the_target_is_hidden_without_the_flag_and_without_the_permission(): void
    {
        $cashier = $this->memberOf($this->tenantId, SystemRole::Cashier);
        $this->assertNotContains('boms', array_column($this->actingAs($cashier)->getJson(route('import.index'))->json('targets') ?? [], 'key'));

        $this->disableFeature('import.boms');
        $this->assertNotContains('boms', array_column($this->actingAs($this->user)->getJson(route('import.index'))->assertOk()->json('targets'), 'key'));
    }

    /**
     * @param  array<string, string>  $options
     */
    private function validated(string $csv, array $options = []): ImportRun
    {
        $response = $this->actingAs($this->user)->post(route('import.runs.store'), [
            'target' => 'boms',
            'file' => $this->csvFile($csv, 'boms.csv'),
        ], ['Accept' => 'application/json']);
        $response->assertCreated();
        $run = ImportRun::query()->withoutGlobalScopes()->findOrFail((int) $response->json('run.id'));

        $this->saveMapping($this->user, $run, self::MAPPING, $options)->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();

        return $run->refresh();
    }
}

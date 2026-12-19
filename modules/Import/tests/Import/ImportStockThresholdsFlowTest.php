<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ImportStockThresholdsFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private const array MAPPING = ['sku' => 0, 'location' => 1, 'min_quantity' => 2];

    private int $tenantId;

    private User $user;

    private int $mainId;

    private int $warehouseId;

    private int $coffeeId;

    private int $teaId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        $this->enableFeature('import.stock-thresholds');
        $this->enableFeature('import.undo');
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->mainId = $this->location($this->tenantId, 'MAIN', 'Main shop');
        $this->warehouseId = $this->location($this->tenantId, 'WH', 'Warehouse');
        $this->coffeeId = $this->product($this->tenantId, 'COF-1');
        $this->teaId = $this->product($this->tenantId, 'TEA-1');
        $this->actAsTenant($this->tenantId);
    }

    private function location(int $tenantId, string $code, string $name): int
    {
        return (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => $name,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function product(int $tenantId, string $sku): int
    {
        return (int) DB::table('catalog_products')->insertGetId([
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'name' => 'Product '.$sku,
            'type' => 'finished_good',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function threshold(int $tenantId, int $locationId, int $productId, ?string $value = null): ?string
    {
        if ($value !== null) {
            DB::table('inventory_stock_thresholds')->insert([
                'tenant_id' => $tenantId,
                'location_id' => $locationId,
                'product_id' => $productId,
                'min_quantity' => $value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $stored = DB::table('inventory_stock_thresholds')->where('tenant_id', $tenantId)->where('location_id', $locationId)->where('product_id', $productId)->value('min_quantity');

        return $stored === null ? null : (string) $stored;
    }

    private function thresholdCount(?int $tenantId = null): int
    {
        return DB::table('inventory_stock_thresholds')->where('tenant_id', $tenantId ?? $this->tenantId)->count();
    }

    private function csv(string ...$rows): string
    {
        return implode("\n", ['Cikkszám;Raktár;Minimum készlet', ...$rows])."\n";
    }

    private function upload(string $content, ?User $user = null): ImportRun
    {
        $response = $this->actingAs($user ?? $this->user)->post(route('import.runs.store'), [
            'target' => 'stock_thresholds',
            'file' => $this->csvFile($content, 'thresholds.csv'),
        ], ['Accept' => 'application/json']);
        $response->assertCreated();

        return ImportRun::query()->withoutGlobalScopes()->findOrFail((int) $response->json('run.id'));
    }

    /**
     * @param  array<string, string>  $options
     */
    private function validated(string $csv, array $options = []): ImportRun
    {
        $run = $this->upload($csv);

        $this->saveMapping($this->user, $run, self::MAPPING, $options)->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();

        return $run->refresh();
    }

    private function start(ImportRun $run, ?User $user = null): void
    {
        $this->actingAs($user ?? $this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();
    }

    public function test_the_target_is_offered_with_suggested_hungarian_column_mapping(): void
    {
        $this->disableFeature('import.customers');

        $index = $this->actingAs($this->user)->getJson(route('import.index'))->assertOk();
        $this->assertSame(['stock_thresholds'], array_column($index->json('targets'), 'key'));
        $this->assertSame('Minimum készlet', $index->json('targets.0.label'));

        $run = $this->upload($this->csv('COF-1;MAIN;5'));
        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();

        $this->assertSame(0, $show->json('suggested_mapping.sku'));
        $this->assertSame(1, $show->json('suggested_mapping.location'));
        $this->assertSame(2, $show->json('suggested_mapping.min_quantity'));
        $this->assertSame('Minimum készlet', $show->json('run.target_label'));
    }

    public function test_the_stock_and_the_threshold_targets_have_their_own_labels_and_flags(): void
    {
        $this->disableFeature('import.customers');
        $this->enableFeature('import.stock');

        $targets = $this->actingAs($this->user)->getJson(route('import.index'))->assertOk()->json('targets');
        $labels = array_combine(array_column($targets, 'key'), array_column($targets, 'label'));
        $this->assertSame(['stock' => 'Induló készlet', 'stock_thresholds' => 'Minimum készlet'], $labels);

        $this->disableFeature('import.stock-thresholds');
        $this->assertSame(['stock'], array_column($this->actingAs($this->user)->getJson(route('import.index'))->json('targets'), 'key'));
    }

    public function test_validation_and_dry_run_write_nothing(): void
    {
        $run = $this->validated($this->csv('COF-1;MAIN;5', 'TEA-1;WH;2,5'));

        $this->assertSame('validated', $run->status->value);
        $this->assertSame(2, $run->rows_created);

        $this->actingAs($this->user)->postJson(route('import.runs.dry-run', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('dry_run_done', $run->status->value);
        $this->assertSame(2, $run->rows_created);
        $this->assertSame(0, $this->thresholdCount());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'inventory.stock.threshold_changed')->count());
    }

    public function test_apply_creates_updates_and_leaves_equal_thresholds_with_an_audit_trail(): void
    {
        $this->threshold($this->tenantId, $this->mainId, $this->teaId, '1.000');
        $this->threshold($this->tenantId, $this->warehouseId, $this->coffeeId, '7.000');

        $run = $this->validated($this->csv('COF-1;MAIN;5', 'TEA-1;MAIN;4,5', 'COF-1;Warehouse;7', 'TEA-1;WH;0'));
        $this->start($run);

        $run->refresh();
        $this->assertSame('completed', $run->status->value);
        $this->assertSame(2, $run->rows_created);
        $this->assertSame(1, $run->rows_updated);
        $this->assertSame(1, $run->rows_unchanged);
        $this->assertSame('5.000', $this->threshold($this->tenantId, $this->mainId, $this->coffeeId));
        $this->assertSame('4.500', $this->threshold($this->tenantId, $this->mainId, $this->teaId));
        $this->assertSame('7.000', $this->threshold($this->tenantId, $this->warehouseId, $this->coffeeId));
        $this->assertSame('0.000', $this->threshold($this->tenantId, $this->warehouseId, $this->teaId));

        $audit = DB::table('core_audit_logs')->where('action', 'inventory.stock.threshold_changed')->get();
        $this->assertCount(3, $audit);

        foreach ($audit as $row) {
            $this->assertSame($this->user->id, (int) $row->actor_id);
        }
    }

    public function test_the_same_file_run_again_changes_nothing(): void
    {
        $csv = $this->csv('COF-1;MAIN;5', 'TEA-1;MAIN;2');
        $this->start($this->validated($csv));

        $second = $this->validated($csv);
        $this->assertSame(2, $second->rows_unchanged);
        $this->start($second);

        $this->assertSame(2, $second->refresh()->rows_unchanged);
        $this->assertSame(0, $second->rows_created + $second->rows_updated);
        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'inventory.stock.threshold_changed')->count());
    }

    public function test_an_existing_threshold_is_kept_when_the_run_skips_existing_rows(): void
    {
        $this->threshold($this->tenantId, $this->mainId, $this->coffeeId, '3.000');

        $run = $this->validated($this->csv('COF-1;MAIN;9', 'TEA-1;MAIN;2'), ['on_existing' => 'skip']);
        $this->start($run);

        $run->refresh();
        $this->assertSame(1, $run->rows_created);
        $this->assertSame(1, $run->rows_skipped);
        $this->assertSame('3.000', $this->threshold($this->tenantId, $this->mainId, $this->coffeeId));
    }

    public function test_row_errors_are_reported_per_row_and_the_good_rows_are_written(): void
    {
        $run = $this->validated($this->csv(
            'COF-1;MAIN;5',
            'NOPE;MAIN;1',
            'TEA-1;NOWHERE;1',
            'TEA-1;MAIN;-4',
            'TEA-1;MAIN;1,23456',
            'COF-1;MAIN;9',
            ';MAIN;1',
            'TEA-1;MAIN;',
        ));

        $this->assertSame(1, $run->rows_created);
        $this->assertSame(7, $run->rows_failed);

        $this->start($run);

        $run->refresh();
        $this->assertSame('completed_with_errors', $run->status->value);
        $this->assertSame(1, $this->thresholdCount());
        $this->assertSame('5.000', $this->threshold($this->tenantId, $this->mainId, $this->coffeeId));

        $codes = DB::table('import_run_rows')->where('run_id', $run->id)->where('phase', 'apply')->where('outcome', 'failed')->orderBy('row_number')->pluck('issues')
            ->map(static fn (mixed $issues): string => (string) (json_decode((string) $issues, true)[0]['code'] ?? ''))
            ->all();
        $this->assertSame(['unknown_product', 'unknown_location', 'quantity_negative', 'quantity_precision', 'duplicate_key_in_file', 'required_missing', 'required_missing'], $codes);

        $report = $this->actingAs($this->user)->get(route('import.runs.errors', ['run' => $run->id]))->assertOk();
        $this->assertStringContainsString('Ilyen cikkszámú vagy vonalkódú termék nincs a katalógusban.', $report->streamedContent());
    }

    public function test_an_inactive_location_is_a_row_error(): void
    {
        DB::table('inventory_locations')->where('id', $this->warehouseId)->update(['active' => false]);

        $run = $this->validated($this->csv('COF-1;WH;5', 'COF-1;MAIN;5'));
        $this->start($run);

        $this->assertSame(1, $run->refresh()->rows_failed);
        $this->assertSame(1, $this->thresholdCount());
    }

    public function test_the_import_needs_the_stock_manage_permission(): void
    {
        $file = $this->csvFile($this->csv('COF-1;MAIN;1'), 'thresholds.csv');

        $cashier = $this->memberOf($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->post(route('import.runs.store'), ['target' => 'stock_thresholds', 'file' => $file], ['Accept' => 'application/json'])->assertForbidden();

        $importer = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Importer', ['import.view', 'import.run']));
        $this->actingAs($importer)->getJson(route('import.index'))->assertOk()->assertJsonCount(0, 'targets');
        $this->actingAs($importer)->post(route('import.runs.store'), ['target' => 'stock_thresholds', 'file' => $file], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($importer)->get(route('import.sample', ['target' => 'stock_thresholds']))->assertForbidden();

        $allowed = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Threshold importer', ['import.view', 'import.run', 'inventory.stock.manage']));
        $this->actingAs($allowed)->get(route('import.sample', ['target' => 'stock_thresholds']))->assertOk();
        $this->assertSame(0, $this->thresholdCount());
    }

    public function test_the_target_is_hidden_while_its_flag_is_off(): void
    {
        $this->disableFeature('import.stock-thresholds');

        $index = $this->actingAs($this->user)->getJson(route('import.index'))->assertOk();
        $this->assertNotContains('stock_thresholds', array_column($index->json('targets'), 'key'));
        $this->actingAs($this->user)->post(route('import.runs.store'), ['target' => 'stock_thresholds', 'file' => $this->csvFile($this->csv('COF-1;MAIN;1'), 'thresholds.csv')], ['Accept' => 'application/json'])->assertNotFound();
        $this->actingAs($this->user)->get(route('import.sample', ['target' => 'stock_thresholds']))->assertNotFound();
    }

    public function test_the_target_is_refused_when_the_plan_has_no_inventory_module(): void
    {
        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'inventory', actor: 'test');

        $this->actingAs($this->user)->post(route('import.runs.store'), ['target' => 'stock_thresholds', 'file' => $this->csvFile($this->csv('COF-1;MAIN;1'), 'thresholds.csv')], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($this->user)->get(route('import.sample', ['target' => 'stock_thresholds']))->assertForbidden();
        $this->assertSame(0, $this->thresholdCount());
    }

    public function test_another_tenant_cannot_use_the_run_and_cannot_reach_foreign_locations_or_products(): void
    {
        [$otherTenantId, $other] = $this->tenantWithMember(SystemRole::Manager);
        $foreignLocation = $this->location($otherTenantId, 'OTHER', 'Other shop');
        $foreignProduct = $this->product($otherTenantId, 'B-ONLY');
        $this->threshold($otherTenantId, $foreignLocation, $foreignProduct, '2.000');

        $run = $this->validated($this->csv('COF-1;MAIN;5', 'B-ONLY;MAIN;9', 'COF-1;OTHER;9'));
        $this->assertSame(1, $run->rows_created);
        $this->assertSame(2, $run->rows_failed);
        $this->start($run);

        $this->assertSame(1, $this->thresholdCount());
        $this->assertSame('2.000', $this->threshold($otherTenantId, $foreignLocation, $foreignProduct));
        $this->assertSame(1, $this->thresholdCount($otherTenantId));

        $this->actAsTenant($otherTenantId);
        $this->actingAs($other)->getJson(route('import.runs.show', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($other)->postJson(route('import.runs.start', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($other)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertNotFound();

        $otherRun = $this->upload($this->csv('COF-1;OTHER;4', 'B-ONLY;OTHER;8'), $other);
        $this->saveMapping($other, $otherRun, self::MAPPING)->assertOk();
        $this->actingAs($other)->postJson(route('import.runs.validate', ['run' => $otherRun->id]))->assertOk();
        $this->assertSame(1, $otherRun->refresh()->rows_failed);
        $this->assertSame(1, $otherRun->rows_updated);
        $this->start($otherRun, $other);

        $this->assertSame('8.000', $this->threshold($otherTenantId, $foreignLocation, $foreignProduct));
        $this->assertSame('5.000', $this->threshold($this->tenantId, $this->mainId, $this->coffeeId));
        $this->assertSame(1, $this->thresholdCount());
    }

    public function test_reverting_restores_previous_values_removes_created_ones_and_keeps_later_edits(): void
    {
        $this->threshold($this->tenantId, $this->mainId, $this->teaId, '1.000');
        $this->threshold($this->tenantId, $this->warehouseId, $this->teaId, '6.000');

        $run = $this->validated($this->csv('COF-1;MAIN;5', 'TEA-1;MAIN;4', 'TEA-1;WH;8'));
        $this->start($run);

        DB::table('inventory_stock_thresholds')->where('location_id', $this->warehouseId)->where('product_id', $this->teaId)->update(['min_quantity' => '11.000']);

        $this->actingAs($this->user)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('partially_reverted', $run->status->value);
        $this->assertSame(2, $run->rows_reverted);
        $this->assertSame(1, $run->rows_revert_skipped);
        $this->assertNull($this->threshold($this->tenantId, $this->mainId, $this->coffeeId));
        $this->assertSame('1.000', $this->threshold($this->tenantId, $this->mainId, $this->teaId));
        $this->assertSame('11.000', $this->threshold($this->tenantId, $this->warehouseId, $this->teaId));
        $this->assertSame('modified_since_import', DB::table('import_run_changes')->where('run_id', $run->id)->where('revert_outcome', 'skipped')->value('revert_reason'));
    }

    public function test_another_tenant_cannot_revert_the_run(): void
    {
        $run = $this->validated($this->csv('COF-1;MAIN;5'));
        $this->start($run);

        [$otherTenantId, $other] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenantId);

        $this->actingAs($other)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertNotFound();
        $this->assertSame('5.000', $this->threshold($this->tenantId, $this->mainId, $this->coffeeId));
    }
}

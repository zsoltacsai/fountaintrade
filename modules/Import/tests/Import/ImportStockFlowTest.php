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

final class ImportStockFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private const array MAPPING = ['sku' => 0, 'location' => 1, 'quantity' => 2];

    private int $tenantId;

    private User $user;

    private int $mainId;

    private int $coffeeId;

    private int $teaId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        $this->enableFeature('import.stock');
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->mainId = $this->location('MAIN', 'Main shop');
        $this->location('WH', 'Warehouse');
        $this->coffeeId = $this->product('COF-1');
        $this->teaId = $this->product('TEA-1');
        $this->actAsTenant($this->tenantId);
    }

    private function location(string $code, string $name, bool $active = true): int
    {
        return (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $this->tenantId,
            'code' => $code,
            'name' => $name,
            'active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function product(string $sku): int
    {
        return (int) DB::table('catalog_products')->insertGetId([
            'tenant_id' => $this->tenantId,
            'sku' => $sku,
            'name' => 'Product '.$sku,
            'type' => 'finished_good',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function csv(string ...$rows): string
    {
        return implode("\n", ['Cikkszám;Raktár;Mennyiség', ...$rows])."\n";
    }

    private function upload(string $content, ?User $user = null): ImportRun
    {
        $response = $this->actingAs($user ?? $this->user)->post(route('import.runs.store'), [
            'target' => 'stock',
            'file' => $this->csvFile($content, 'stock.csv'),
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

    private function start(ImportRun $run): void
    {
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();
    }

    private function quantity(int $locationId, int $productId): ?string
    {
        $value = DB::table('inventory_stock_levels')->where('location_id', $locationId)->where('product_id', $productId)->value('quantity');

        return $value === null ? null : (string) $value;
    }

    private function movements(): int
    {
        return DB::table('inventory_stock_movements')->where('tenant_id', $this->tenantId)->count();
    }

    public function test_the_target_is_offered_with_suggested_hungarian_column_mapping(): void
    {
        $this->disableFeature('import.customers');

        $index = $this->actingAs($this->user)->getJson(route('import.index'))->assertOk();
        $this->assertSame(['stock'], array_column($index->json('targets'), 'key'));
        $this->assertSame('Induló készlet', $index->json('targets.0.label'));

        $run = $this->upload($this->csv('COF-1;MAIN;5'));
        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();

        $this->assertSame(0, $show->json('suggested_mapping.sku'));
        $this->assertSame(1, $show->json('suggested_mapping.location'));
        $this->assertSame(2, $show->json('suggested_mapping.quantity'));
        $this->assertSame('keep', $show->json('target_options.0.default'));
    }

    public function test_the_target_picker_lists_customers_products_and_stock_together(): void
    {
        $this->enableFeature('import.products');

        $targets = $this->actingAs($this->user)->getJson(route('import.index'))->assertOk()->json('targets');
        $keys = array_column($targets, 'key');
        sort($keys);

        $this->assertSame(['customers', 'products', 'stock'], $keys);
        $this->assertSame(['Induló készlet'], array_column(array_filter($targets, static fn (array $target): bool => $target['key'] === 'stock'), 'label'));

        $this->disableFeature('import.customers');
        $this->disableFeature('import.products');
        $this->assertSame(['stock'], array_column($this->actingAs($this->user)->getJson(route('import.index'))->assertOk()->json('targets'), 'key'));
    }

    public function test_validation_and_dry_run_book_nothing(): void
    {
        $run = $this->validated($this->csv('COF-1;MAIN;5', 'TEA-1;WH;2,5'));

        $this->assertSame('validated', $run->status->value);
        $this->assertSame(2, $run->rows_created);

        $this->actingAs($this->user)->postJson(route('import.runs.dry-run', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('dry_run_done', $run->status->value);
        $this->assertSame(2, $run->rows_created);
        $this->assertSame(0, $this->movements());
        $this->assertSame(0, DB::table('inventory_stock_levels')->where('tenant_id', $this->tenantId)->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'inventory.stock.changed')->count());
    }

    public function test_apply_books_adjustments_with_the_run_id_in_the_audit(): void
    {
        $run = $this->validated($this->csv('COF-1;MAIN;5', 'TEA-1;Warehouse;2,5', 'COF-1;WH;0'));
        $this->start($run);

        $run->refresh();
        $this->assertSame('completed', $run->status->value);
        $this->assertSame(2, $run->rows_created);
        $this->assertSame(1, $run->rows_unchanged);
        $this->assertSame('5.000', $this->quantity($this->mainId, $this->coffeeId));
        $this->assertSame('2.500', $this->quantity((int) DB::table('inventory_locations')->where('code', 'WH')->value('id'), $this->teaId));
        $this->assertSame(2, $this->movements());
        $this->assertSame(['adjustment'], DB::table('inventory_stock_movements')->distinct()->pluck('reason')->all());

        $audit = DB::table('core_audit_logs')->where('action', 'inventory.stock.changed')->get();
        $this->assertCount(2, $audit);

        foreach ($audit as $row) {
            $context = json_decode((string) $row->context, true);
            $this->assertSame($run->id, $context['import_run_id'] ?? null);
            $this->assertSame($this->user->id, (int) $row->actor_id);
        }

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'import.run.completed')->count());
    }

    public function test_the_same_file_run_again_does_not_double_the_stock(): void
    {
        $csv = $this->csv('COF-1;MAIN;5', 'TEA-1;MAIN;2');

        $first = $this->validated($csv);
        $this->start($first);
        $this->assertSame(2, $this->movements());

        $second = $this->validated($csv);
        $this->assertSame(2, $second->rows_unchanged);
        $this->start($second);

        $second->refresh();
        $this->assertSame('completed', $second->status->value);
        $this->assertSame(2, $second->rows_unchanged);
        $this->assertSame(0, $second->rows_created);
        $this->assertSame('5.000', $this->quantity($this->mainId, $this->coffeeId));
        $this->assertSame(2, $this->movements());
    }

    public function test_an_old_file_replayed_after_trading_leaves_the_stock_alone_and_reports_skips(): void
    {
        $csv = $this->csv('COF-1;MAIN;5');
        $this->start($this->validated($csv));

        DB::table('inventory_stock_levels')->where('location_id', $this->mainId)->update(['quantity' => '3.000']);
        DB::table('inventory_stock_movements')->insert([
            'tenant_id' => $this->tenantId, 'location_id' => $this->mainId, 'product_id' => $this->coffeeId,
            'quantity' => '-2.000', 'reason' => 'issue', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $replay = $this->validated($csv);
        $this->assertSame(1, $replay->rows_skipped);
        $this->assertSame(1, $replay->rows_warning);
        $this->start($replay);

        $this->assertSame('3.000', $this->quantity($this->mainId, $this->coffeeId));

        $reconcile = $this->validated($csv, ['existing_stock' => 'reconcile']);
        $this->assertSame(1, $reconcile->rows_updated);
        $this->start($reconcile);

        $this->assertSame('5.000', $this->quantity($this->mainId, $this->coffeeId));
    }

    public function test_an_ambiguous_separator_only_warns_by_default_and_blocks_the_start_under_require_clean(): void
    {
        $csv = $this->csv('COF-1;MAIN;1,500', 'TEA-1;MAIN;0,125');

        $lenient = $this->validated($csv);
        $this->assertSame(2, $lenient->rows_created);
        $this->assertSame(1, $lenient->rows_warning);
        $this->start($lenient);
        $this->assertSame('1.500', $this->quantity($this->mainId, $this->coffeeId));
        $this->assertSame('0.125', $this->quantity($this->mainId, $this->teaId));

        DB::table('inventory_stock_levels')->where('tenant_id', $this->tenantId)->delete();
        DB::table('inventory_stock_movements')->where('tenant_id', $this->tenantId)->delete();

        $strict = $this->validated($csv, ['error_policy' => 'require_clean']);
        $this->assertSame(0, $strict->rows_failed);
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $strict->id]))->assertStatus(422);
        $this->assertSame(0, $this->movements());

        $clean = $this->validated($this->csv('COF-1;MAIN;1,5', 'TEA-1;MAIN;0,125'), ['error_policy' => 'require_clean']);
        $this->start($clean);
        $this->assertSame('1.500', $this->quantity($this->mainId, $this->coffeeId));
    }

    public function test_row_errors_are_reported_per_row_and_the_good_rows_are_booked(): void
    {
        $run = $this->validated($this->csv(
            'COF-1;MAIN;5',
            'NOPE;MAIN;1',
            'TEA-1;NOWHERE;1',
            'TEA-1;MAIN;-4',
            'TEA-1;MAIN;1,23456',
            'COF-1;MAIN;9',
            ';MAIN;1',
        ));

        $this->assertSame(1, $run->rows_created);
        $this->assertSame(6, $run->rows_failed);

        $this->start($run);
        $run->refresh();

        $this->assertSame('completed_with_errors', $run->status->value);
        $this->assertSame('5.000', $this->quantity($this->mainId, $this->coffeeId));
        $this->assertSame(1, $this->movements());

        $codes = DB::table('import_run_rows')->where('run_id', $run->id)->where('phase', 'apply')->where('outcome', 'failed')->orderBy('row_number')->pluck('issues')
            ->map(static fn (mixed $issues): string => (string) (json_decode((string) $issues, true)[0]['code'] ?? ''))
            ->all();
        $this->assertSame(['unknown_product', 'unknown_location', 'quantity_negative', 'quantity_precision', 'duplicate_key_in_file', 'required_missing'], $codes);

        $report = $this->actingAs($this->user)->get(route('import.runs.errors', ['run' => $run->id]))->assertOk();
        $this->assertStringContainsString('Ilyen cikkszámú vagy vonalkódú termék nincs a katalógusban.', $report->streamedContent());
    }

    public function test_a_file_without_a_location_column_uses_the_only_active_location(): void
    {
        DB::table('inventory_locations')->where('code', 'WH')->update(['active' => false]);

        $run = $this->upload("Cikkszám;Mennyiség\nCOF-1;4\n");
        $this->saveMapping($this->user, $run, ['sku' => 0, 'location' => null, 'quantity' => 1])->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $run->refresh();

        $this->assertSame(1, $run->rows_created);
        $this->assertSame(1, $run->rows_warning);
        $this->start($run);

        $this->assertSame('4.000', $this->quantity($this->mainId, $this->coffeeId));
    }

    public function test_the_import_needs_the_stock_manage_permission(): void
    {
        $cashier = $this->memberOf($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->post(route('import.runs.store'), ['target' => 'stock', 'file' => $this->csvFile($this->csv('COF-1;MAIN;1'))], ['Accept' => 'application/json'])->assertForbidden();

        $roleId = $this->customRoleId($this->tenantId, 'Importer', ['import.view', 'import.run']);
        $importer = $this->memberOf($this->tenantId, $roleId);
        $this->actingAs($importer)->getJson(route('import.index'))->assertOk()->assertJsonCount(0, 'targets');
        $this->actingAs($importer)->post(route('import.runs.store'), ['target' => 'stock', 'file' => $this->csvFile($this->csv('COF-1;MAIN;1'))], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs($importer)->get(route('import.sample', ['target' => 'stock']))->assertForbidden();

        $withStock = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Stock importer', ['import.view', 'import.run', 'inventory.stock.manage']));
        $this->actingAs($withStock)->get(route('import.sample', ['target' => 'stock']))->assertOk();
    }

    public function test_the_target_is_hidden_while_its_flag_is_off(): void
    {
        $this->disableFeature('import.stock');

        $index = $this->actingAs($this->user)->getJson(route('import.index'))->assertOk();
        $this->assertNotContains('stock', array_column($index->json('targets'), 'key'));
        $this->actingAs($this->user)->post(route('import.runs.store'), ['target' => 'stock', 'file' => $this->csvFile($this->csv('COF-1;MAIN;1'))], ['Accept' => 'application/json'])->assertNotFound();

        $this->disableFeature('import.customers');
        $this->actingAs($this->user)->getJson(route('import.index'))->assertNotFound();
    }

    public function test_another_tenant_cannot_see_or_use_the_run_and_its_locations(): void
    {
        $run = $this->validated($this->csv('COF-1;MAIN;5'));

        [$otherTenantId, $other] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenantId);

        $this->actingAs($other)->getJson(route('import.runs.show', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($other)->postJson(route('import.runs.start', ['run' => $run->id]))->assertNotFound();
        $this->assertSame(0, $this->movements());
        Storage::disk((string) config('import.disk'))->assertExists("tenants/{$this->tenantId}/imports/{$run->id}/source.csv");
    }
}

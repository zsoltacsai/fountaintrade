<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ImportRevertFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();

        foreach (['import.products', 'import.suppliers', 'import.stock', 'import.undo'] as $flag) {
            $this->enableFeature($flag);
        }

        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager, 'premium');
        $this->actAsTenant($this->tenantId);
    }

    /**
     * @param  array<string, int|null>  $mapping
     * @param  array<string, string>  $options
     */
    private function runImport(string $target, string $csv, array $mapping, array $options = []): ImportRun
    {
        $run = $this->uploadedRun($this->user, $csv, $target.'.csv', $target);

        $this->saveMapping($this->user, $run, $mapping, $options)->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();

        return $run->refresh();
    }

    private function revert(ImportRun $run, ?User $user = null): void
    {
        $this->actingAs($user ?? $this->user)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertOk();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function customer(array $attributes): int
    {
        return (int) DB::table('customers_customers')->insertGetId(array_merge([
            'tenant_id' => $this->tenantId,
            'name' => 'Existing',
            'type' => 'private_person',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function customerCount(): int
    {
        return DB::table('customers_customers')->where('tenant_id', $this->tenantId)->count();
    }

    private function location(string $code = 'MAIN'): int
    {
        return (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $this->tenantId,
            'code' => $code,
            'name' => 'Location '.$code,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(string $sku, array $attributes = []): int
    {
        return (int) DB::table('catalog_products')->insertGetId(array_merge([
            'tenant_id' => $this->tenantId,
            'sku' => $sku,
            'name' => 'Product '.$sku,
            'type' => 'finished_good',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function quantity(int $locationId, int $productId): string
    {
        return (string) DB::table('inventory_stock_levels')->where('location_id', $locationId)->where('product_id', $productId)->value('quantity');
    }

    public function test_reverting_created_customers_deletes_only_what_the_run_created(): void
    {
        $existing = $this->customer(['name' => 'Untouched', 'email' => 'untouched@example.test']);

        $run = $this->runImport('customers', "name;email\nAnna;anna@example.test\nBela;bela@example.test\n", ['name' => 0, 'email' => 1]);

        $this->assertSame(3, $this->customerCount());
        $this->assertSame(2, $run->rows_created);

        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
        $this->assertTrue($show->json('revert.available'));
        $this->assertSame(2, $show->json('revert.pending'));

        $this->revert($run);

        $run->refresh();
        $this->assertSame('reverted', $run->status->value);
        $this->assertSame(2, $run->rows_reverted);
        $this->assertSame(0, $run->rows_revert_skipped);
        $this->assertSame(1, $this->customerCount());
        $this->assertSame($existing, (int) DB::table('customers_customers')->value('id'));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'import.run.revert_started')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'import.run.reverted')->count());
        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'customers.customer.deleted')->count());

        $again = $this->actingAs($this->user)->postJson(route('import.runs.revert', ['run' => $run->id]));
        $again->assertStatus(422);
        $this->assertSame(1, $this->customerCount());

        $this->assertFalse($this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->json('revert.available'));
    }

    public function test_reverting_updates_restores_previous_values_and_leaves_records_edited_since(): void
    {
        $first = $this->customer(['name' => 'First', 'email' => 'first@example.test', 'phone' => '111']);
        $second = $this->customer(['name' => 'Second', 'email' => 'second@example.test', 'phone' => '222']);

        $run = $this->runImport('customers', "name;email;phone\nFirst;first@example.test;333\nSecond;second@example.test;444\n", ['name' => 0, 'email' => 1, 'phone' => 2]);

        $this->assertSame(2, $run->rows_updated);
        $this->assertSame('333', DB::table('customers_customers')->where('id', $first)->value('phone'));

        DB::table('customers_customers')->where('id', $second)->update(['city' => 'Edited later']);

        $this->revert($run);

        $run->refresh();
        $this->assertSame('partially_reverted', $run->status->value);
        $this->assertSame(1, $run->rows_reverted);
        $this->assertSame(1, $run->rows_revert_skipped);
        $this->assertSame('111', DB::table('customers_customers')->where('id', $first)->value('phone'));
        $this->assertSame('444', DB::table('customers_customers')->where('id', $second)->value('phone'));

        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
        $this->assertSame('modified_since_import', $show->json('revert.skipped_rows.0.reason'));
        $this->assertSame(3, $show->json('revert.skipped_rows.0.row_number'));
        $this->assertFalse($show->json('revert.available'));

        $report = $this->actingAs($this->user)->get(route('import.runs.revert-report', ['run' => $run->id]))->assertOk();
        $this->assertStringContainsString('modified_since_import', $report->streamedContent());
    }

    public function test_a_customer_that_a_sale_refers_to_is_kept(): void
    {
        $run = $this->runImport('customers', "name;email\nAnna;anna@example.test\n", ['name' => 0, 'email' => 1]);
        $customerId = (int) DB::table('customers_customers')->value('id');

        DB::table('pos_sales')->insert([
            'tenant_id' => $this->tenantId,
            'location_id' => $this->location(),
            'customer_id' => $customerId,
            'currency_code' => 'HUF',
            'payment_method' => 'cash',
            'net_total' => 100,
            'vat_total' => 27,
            'gross_total' => 127,
            'paid_total' => 127,
            'change_total' => 0,
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->revert($run);

        $run->refresh();
        $this->assertSame('partially_reverted', $run->status->value);
        $this->assertSame(1, $this->customerCount());
        $this->assertSame('record_in_use', DB::table('import_run_changes')->where('run_id', $run->id)->value('revert_reason'));
    }

    public function test_nothing_is_recorded_and_nothing_can_be_reverted_while_the_flag_is_off(): void
    {
        $this->disableFeature('import.undo');

        $run = $this->runImport('customers', "name;email\nAnna;anna@example.test\n", ['name' => 0, 'email' => 1]);

        $this->assertSame(0, DB::table('import_run_changes')->count());
        $this->actingAs($this->user)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertNotFound();
        $this->assertFalse($this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->json('revert.enabled'));

        $this->enableFeature('import.undo');
        $this->actingAs($this->user)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertStatus(422);
        $this->assertSame(1, $this->customerCount());
    }

    public function test_the_undo_permission_the_target_permission_and_the_window_are_enforced(): void
    {
        $run = $this->runImport('customers', "name;email\nAnna;anna@example.test\n", ['name' => 0, 'email' => 1]);

        $cashier = $this->memberOf($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertForbidden();

        $withoutTarget = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Undoer', ['import.view', 'import.run', 'import.undo']));
        $this->actingAs($withoutTarget)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertForbidden();

        DB::table('import_run_changes')->where('run_id', $run->id)->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($this->user)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertStatus(422);
        $this->assertSame(1, $this->customerCount());
        $this->assertFalse($this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->json('revert.available'));
    }

    public function test_another_tenant_cannot_revert_or_see_the_run(): void
    {
        $run = $this->runImport('customers', "name;email\nAnna;anna@example.test\n", ['name' => 0, 'email' => 1]);

        [$otherTenantId, $stranger] = $this->tenantWithMember(SystemRole::Manager, 'premium');
        $this->actAsTenant($otherTenantId);

        $this->actingAs($stranger)->postJson(route('import.runs.revert', ['run' => $run->id]))->assertNotFound();
        $this->actingAs($stranger)->get(route('import.runs.revert-report', ['run' => $run->id]))->assertNotFound();

        $this->actAsTenant($this->tenantId);
        $this->assertSame(1, $this->customerCount());
        $this->assertSame(1, DB::table('import_run_changes')->where('run_id', $run->id)->whereNull('revert_outcome')->count());
    }

    public function test_reverting_suppliers_keeps_the_ones_with_receipts(): void
    {
        $run = $this->runImport('suppliers', "name;tax\nAlpha Ltd;11111111-2-42\nBeta Ltd;22222222-2-42\n", ['name' => 0, 'tax_number' => 1]);

        $this->assertSame(2, DB::table('purchasing_suppliers')->where('tenant_id', $this->tenantId)->count());

        DB::table('purchasing_receipts')->insert([
            'tenant_id' => $this->tenantId,
            'supplier_id' => (int) DB::table('purchasing_suppliers')->where('name', 'Alpha Ltd')->value('id'),
            'location_id' => $this->location(),
            'currency_code' => 'HUF',
            'net_total' => 100,
            'vat_total' => 27,
            'gross_total' => 127,
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->revert($run);

        $this->assertSame('partially_reverted', $run->refresh()->status->value);
        $this->assertSame(['Alpha Ltd'], DB::table('purchasing_suppliers')->where('tenant_id', $this->tenantId)->pluck('name')->all());
    }

    public function test_reverting_products_deletes_created_ones_and_restores_updated_ones(): void
    {
        $updatedId = $this->product('UPD-1', ['name' => 'Old name', 'description' => 'Old description']);
        DB::table('catalog_product_barcodes')->insert([
            'tenant_id' => $this->tenantId,
            'product_id' => $updatedId,
            'barcode' => '5901234123457',
            'barcode_key' => '5901234123457',
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $stockedId = $this->product('STK-1');

        $location = $this->location();
        app(StockLedger::class)->record(new StockMovementInput($location, $stockedId, '1.000', StockMovementReason::Adjustment));

        $run = $this->runImport(
            'products',
            "sku;name;description;barcode\nUPD-1;New name;New description;4006381333931\nNEW-1;Brand new;;\nSTK-1;Renamed stocked;;\n",
            ['sku' => 0, 'name' => 1, 'description' => 2, 'barcode' => 3],
        );

        $this->assertSame(1, $run->rows_created);
        $this->assertSame(2, $run->rows_updated);
        $this->assertSame('New name', DB::table('catalog_products')->where('id', $updatedId)->value('name'));

        $this->revert($run);

        $run->refresh();
        $this->assertSame('reverted', $run->status->value);
        $this->assertSame(3, $run->rows_reverted);
        $this->assertSame('Old name', DB::table('catalog_products')->where('id', $updatedId)->value('name'));
        $this->assertSame('Old description', DB::table('catalog_products')->where('id', $updatedId)->value('description'));
        $this->assertSame(['5901234123457'], DB::table('catalog_product_barcodes')->where('product_id', $updatedId)->pluck('barcode')->all());
        $this->assertSame(0, DB::table('catalog_products')->where('sku', 'NEW-1')->count());
        $this->assertSame('Product STK-1', DB::table('catalog_products')->where('id', $stockedId)->value('name'));
    }

    public function test_a_created_product_with_stock_is_kept(): void
    {
        $run = $this->runImport('products', "sku;name\nNEW-1;Brand new\n", ['sku' => 0, 'name' => 1]);
        $productId = (int) DB::table('catalog_products')->where('sku', 'NEW-1')->value('id');

        app(StockLedger::class)->record(new StockMovementInput($this->location(), $productId, '2.000', StockMovementReason::Adjustment));

        $this->revert($run);

        $this->assertSame('partially_reverted', $run->refresh()->status->value);
        $this->assertSame(1, DB::table('catalog_products')->where('sku', 'NEW-1')->count());
        $this->assertSame('record_in_use', DB::table('import_run_changes')->where('run_id', $run->id)->value('revert_reason'));
    }

    public function test_reverting_opening_stock_books_an_opposite_movement(): void
    {
        $location = $this->location();
        $coffee = $this->product('COF-1');
        $tea = $this->product('TEA-1');

        $run = $this->runImport('stock', "sku;location;quantity\nCOF-1;MAIN;5\nTEA-1;MAIN;3\n", ['sku' => 0, 'location' => 1, 'quantity' => 2]);

        $this->assertSame('5.000', $this->quantity($location, $coffee));
        $this->assertSame(2, DB::table('inventory_stock_movements')->count());

        app(StockLedger::class)->record(new StockMovementInput($location, $tea, '-2.000', StockMovementReason::Adjustment));

        $this->revert($run);

        $run->refresh();
        $this->assertSame('partially_reverted', $run->status->value);
        $this->assertSame(1, $run->rows_reverted);
        $this->assertSame(1, $run->rows_revert_skipped);
        $this->assertSame('0.000', $this->quantity($location, $coffee));
        $this->assertSame('1.000', $this->quantity($location, $tea));
        $this->assertSame(4, DB::table('inventory_stock_movements')->count());
        $this->assertSame('insufficient_stock', DB::table('import_run_changes')->where('run_id', $run->id)->where('revert_outcome', 'skipped')->value('revert_reason'));
        $this->assertSame(['adjustment'], DB::table('inventory_stock_movements')->distinct()->pluck('reason')->all());
    }

    public function test_expired_snapshots_are_pruned_but_active_ones_stay(): void
    {
        $run = $this->runImport('customers', "name;email\nAnna;anna@example.test\nBela;bela@example.test\n", ['name' => 0, 'email' => 1]);

        DB::table('import_run_changes')->where('run_id', $run->id)->where('row_number', 2)->update(['expires_at' => now()->subMinute()]);

        Artisan::call('ft:import:prune');

        $this->assertSame([3], DB::table('import_run_changes')->where('run_id', $run->id)->pluck('row_number')->all());
    }

    public function test_the_stored_snapshot_is_encrypted(): void
    {
        $this->customer(['name' => 'First', 'email' => 'first@example.test', 'phone' => '+36 30 111 2222']);

        $run = $this->runImport('customers', "name;email;phone\nFirst;first@example.test;333\n", ['name' => 0, 'email' => 1, 'phone' => 2]);

        $raw = (string) DB::table('import_run_changes')->where('run_id', $run->id)->value('before');

        $this->assertStringNotContainsString('111 2222', $raw);
        $this->assertStringNotContainsString('first@example.test', $raw);
    }
}

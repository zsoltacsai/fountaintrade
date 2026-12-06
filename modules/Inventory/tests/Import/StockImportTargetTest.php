<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportResult;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Events\StockChanged;
use FountainTrade\Inventory\Import\StockImportTarget;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Tests\Concerns\InteractsWithInventoryTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class StockImportTargetTest extends TestCase
{
    use InteractsWithInventoryTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $user;

    private Location $location;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->location = $this->createLocation($this->tenantId, ['code' => 'MAIN', 'name' => 'Main shop']);
        [$this->productId] = $this->createProduct($this->tenantId, 'SKU-1', 'Coffee');
        $this->actAsTenant($this->tenantId);
    }

    private function target(): StockImportTarget
    {
        return $this->app->make(StockImportTarget::class);
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function record(array $values = []): ImportRecord
    {
        return new ImportRecord(2, ['sku' => 'SKU-1', 'location' => 'MAIN', 'quantity' => '5', ...$values]);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function context(ImportMode $mode = ImportMode::Apply, array $options = [], int $runId = 7): ImportContext
    {
        return new ImportContext($runId, $this->user->id, $mode, $options);
    }

    /**
     * @param  array<string, string|null>  $values
     * @param  array<string, string>  $options
     */
    private function apply(array $values = [], array $options = [], int $runId = 7): ImportResult
    {
        return $this->target()->apply($this->record($values), $this->context(ImportMode::Apply, $options, $runId));
    }

    /**
     * @param  list<ImportIssue>  $issues
     * @return list<string>
     */
    private function codes(array $issues): array
    {
        return array_map(static fn (ImportIssue $issue): string => $issue->code, $issues);
    }

    private function level(): ?string
    {
        $row = DB::table('inventory_stock_levels')
            ->where('location_id', $this->location->id)
            ->where('product_id', $this->productId)
            ->value('quantity');

        return $row === null ? null : (string) $row;
    }

    private function movements(): int
    {
        return DB::table('inventory_stock_movements')->where('location_id', $this->location->id)->count();
    }

    private function sell(string $quantity): void
    {
        $this->app->make(StockLedger::class)->record(new StockMovementInput(
            $this->location->id,
            $this->productId,
            '-'.$quantity,
            StockMovementReason::Issue,
        ));
    }

    public function test_the_target_declares_its_contract(): void
    {
        $target = $this->target();

        $this->assertSame('stock', $target->key());
        $this->assertSame('inventory', $target->module());
        $this->assertSame('inventory.stock.manage', $target->requiredPermission());
        $this->assertSame('import.stock', $target->featureFlag());
        $this->assertSame([['sku', 'location'], ['barcode', 'location']], $target->naturalKeys());
        $this->assertSame(['sku', 'barcode', 'location', 'quantity'], array_map(static fn ($field): string => $field->key, $target->fields()));
        $this->assertSame('keep', $target->options()[0]->default);
    }

    public function test_a_first_row_books_the_opening_quantity_as_an_adjustment_linked_to_the_run(): void
    {
        $captured = [];
        Event::listen(StockChanged::class, static function (StockChanged $event) use (&$captured): void {
            $captured[] = $event;
        });

        $plan = $this->target()->plan($this->record(['quantity' => '5,5']), $this->context(ImportMode::Plan));
        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertSame(['quantity'], $plan->changedFields);
        $this->assertNull($this->level());

        $result = $this->apply(['quantity' => '5,5']);

        $this->assertSame(ImportOutcome::Created, $result->outcome);
        $this->assertSame('5.500', $this->level());
        $movement = DB::table('inventory_stock_movements')->where('location_id', $this->location->id)->first();
        $this->assertNotNull($movement);
        $this->assertSame('adjustment', $movement->reason);
        $this->assertSame('5.500', $movement->quantity);
        $this->assertSame('Opening stock import #7', $movement->note);
        $this->assertSame($this->user->id, (int) $movement->actor_id);
        $this->assertCount(1, $captured);
        $this->assertSame(7, $captured[0]->importRunId);
        $this->assertSame(7, $captured[0]->toAuditContext()['import_run_id'] ?? null);
    }

    public function test_the_same_file_applied_again_does_not_double_the_stock(): void
    {
        $this->apply();
        $second = $this->apply();

        $this->assertSame(ImportOutcome::Unchanged, $second->outcome);
        $this->assertSame('5.000', $this->level());
        $this->assertSame(1, $this->movements());
    }

    public function test_an_old_file_never_overwrites_stock_that_has_started_to_move(): void
    {
        $this->apply();
        $this->sell('2');

        $replayed = $this->apply();

        $this->assertSame(ImportOutcome::Skipped, $replayed->outcome);
        $this->assertContains('stock_already_present', $this->codes($replayed->issues));
        $this->assertSame('3.000', $this->level());
        $this->assertSame(2, $this->movements());
    }

    public function test_a_row_for_a_product_that_already_has_stock_from_other_sources_is_kept_by_default(): void
    {
        $this->createStockLevel($this->tenantId, $this->location->id, $this->productId, '9.000');

        $result = $this->apply(['quantity' => '4']);

        $this->assertSame(ImportOutcome::Skipped, $result->outcome);
        $this->assertSame('9.000', $this->level());
        $this->assertSame(0, $this->movements());
    }

    public function test_reconcile_books_only_the_difference_and_warns(): void
    {
        $this->apply(['quantity' => '10']);
        $this->sell('4');

        $up = $this->apply(['quantity' => '8'], ['existing_stock' => 'reconcile']);

        $this->assertSame(ImportOutcome::Updated, $up->outcome);
        $this->assertContains('stock_reconciled', $this->codes($up->issues));
        $this->assertSame('8.000', $this->level());

        $down = $this->apply(['quantity' => '0'], ['existing_stock' => 'reconcile']);

        $this->assertSame(ImportOutcome::Updated, $down->outcome);
        $this->assertSame('0.000', $this->level());

        $again = $this->apply(['quantity' => '0'], ['existing_stock' => 'reconcile']);
        $this->assertSame(ImportOutcome::Unchanged, $again->outcome);
        $this->assertSame(4, $this->movements());
        $this->assertSame(
            ['10.000', '-4.000', '2.000', '-8.000'],
            DB::table('inventory_stock_movements')->orderBy('id')->pluck('quantity')->map(static fn (mixed $value): string => (string) $value)->all(),
        );
    }

    public function test_the_general_skip_option_always_keeps_the_current_stock(): void
    {
        $this->apply(['quantity' => '10']);

        $result = $this->apply(['quantity' => '3'], ['existing_stock' => 'reconcile', 'on_existing' => 'skip']);

        $this->assertSame(ImportOutcome::Skipped, $result->outcome);
        $this->assertSame('10.000', $this->level());
    }

    public function test_a_zero_quantity_without_history_writes_nothing(): void
    {
        $result = $this->apply(['quantity' => '0']);

        $this->assertSame(ImportOutcome::Unchanged, $result->outcome);
        $this->assertNull($this->level());
        $this->assertSame(0, $this->movements());
    }

    public function test_product_matching_ignores_surrounding_whitespace_and_case(): void
    {
        $result = $this->apply(['sku' => '  sku-1 ']);

        $this->assertSame(ImportOutcome::Created, $result->outcome);
        $this->assertSame($this->productId, $result->entityId);
    }

    /**
     * @return iterable<string, array{array<string, string|null>, string, string}>
     */
    public static function invalidRows(): iterable
    {
        yield 'unknown product' => [['sku' => 'NOPE'], 'unknown_product', 'sku'];
        yield 'missing sku' => [['sku' => null], 'required_missing', 'sku'];
        yield 'unknown location' => [['location' => 'NOWHERE'], 'unknown_location', 'location'];
        yield 'missing quantity' => [['quantity' => null], 'required_missing', 'quantity'];
        yield 'malformed quantity' => [['quantity' => 'five'], 'invalid_value', 'quantity'];
        yield 'negative quantity' => [['quantity' => '-3'], 'quantity_negative', 'quantity'];
        yield 'too many decimals' => [['quantity' => '1,2345'], 'quantity_precision', 'quantity'];
        yield 'too large' => [['quantity' => '1000000000'], 'quantity_too_large', 'quantity'];
    }

    /**
     * @param  array<string, string|null>  $values
     */
    #[DataProvider('invalidRows')]
    public function test_invalid_rows_fail_in_plan_and_apply_without_writing(array $values, string $code, string $field): void
    {
        $plan = $this->target()->plan($this->record($values), $this->context(ImportMode::Plan));

        $this->assertSame(ImportAction::Invalid, $plan->action);
        $this->assertTrue($plan->hasErrors());
        $this->assertContains([$code, $field], array_map(static fn (ImportIssue $issue): array => [$issue->code, $issue->field], $plan->issues));

        $result = $this->apply($values);

        $this->assertSame(ImportOutcome::Failed, $result->outcome);
        $this->assertSame(0, $this->movements());
        $this->assertNull($this->level());
    }

    public function test_an_ambiguous_decimal_separator_warns_but_is_read_as_a_decimal(): void
    {
        $plan = $this->target()->plan($this->record(['quantity' => '1,500']), $this->context(ImportMode::Plan));

        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertContains('quantity_separator_ambiguous', $this->codes($plan->issues));
        $this->assertFalse($plan->hasErrors());

        $this->apply(['quantity' => '1,500']);
        $this->assertSame('1.500', $this->level());
    }

    public function test_a_location_is_found_by_code_then_by_unique_name(): void
    {
        $this->createLocation($this->tenantId, ['code' => 'WH2', 'name' => 'Warehouse']);

        $byName = $this->target()->plan($this->record(['location' => 'warehouse']), $this->context(ImportMode::Plan));
        $this->assertSame(ImportAction::Create, $byName->action);

        $this->createLocation($this->tenantId, ['code' => 'WH3', 'name' => 'Warehouse']);

        $ambiguous = $this->target()->plan($this->record(['location' => 'Warehouse']), $this->context(ImportMode::Plan));
        $this->assertSame(ImportAction::Invalid, $ambiguous->action);
        $this->assertSame(['ambiguous_location'], $this->codes($ambiguous->issues));

        $byCode = $this->target()->plan($this->record(['location' => 'WH3']), $this->context(ImportMode::Plan));
        $this->assertSame(ImportAction::Create, $byCode->action);
    }

    public function test_a_row_without_location_uses_the_only_active_location_with_a_warning(): void
    {
        $plan = $this->target()->plan($this->record(['location' => null]), $this->context(ImportMode::Plan));

        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertContains('default_location_used', $this->codes($plan->issues));

        $this->createLocation($this->tenantId, ['code' => 'WH2', 'name' => 'Warehouse']);
        $second = $this->target()->plan($this->record(['location' => null]), $this->context(ImportMode::Plan));

        $this->assertSame(ImportAction::Invalid, $second->action);
        $this->assertSame(['location_required'], $this->codes($second->issues));
    }

    public function test_an_inactive_location_is_rejected_and_an_inactive_product_only_warns(): void
    {
        $this->createLocation($this->tenantId, ['code' => 'OLD', 'name' => 'Closed shop', 'active' => false]);

        $inactive = $this->apply(['location' => 'OLD']);
        $this->assertSame(ImportOutcome::Failed, $inactive->outcome);
        $this->assertSame(['location_inactive'], $this->codes($inactive->issues));

        DB::table('catalog_products')->where('id', $this->productId)->update(['active' => false]);
        $plan = $this->target()->plan($this->record(), $this->context(ImportMode::Plan));

        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertContains('product_inactive', $this->codes($plan->issues));
    }

    public function test_locations_and_products_of_other_tenants_are_unknown(): void
    {
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->createLocation($otherTenantId, ['code' => 'THEIRS', 'name' => 'Other shop']);
        $this->createProduct($otherTenantId, 'THEIR-SKU');
        $this->actAsTenant($this->tenantId);

        $location = $this->target()->plan($this->record(['location' => 'THEIRS']), $this->context(ImportMode::Plan));
        $product = $this->target()->plan($this->record(['sku' => 'THEIR-SKU']), $this->context(ImportMode::Plan));

        $this->assertSame(['unknown_location'], $this->codes($location->issues));
        $this->assertSame(['unknown_product'], $this->codes($product->issues));
    }

    public function test_plan_reports_the_same_action_apply_takes_and_never_writes(): void
    {
        $this->apply(['quantity' => '2']);
        $before = $this->movements();

        $skip = $this->target()->plan($this->record(['quantity' => '9']), $this->context(ImportMode::Plan));
        $update = $this->target()->plan($this->record(['quantity' => '9']), $this->context(ImportMode::Plan, ['existing_stock' => 'reconcile']));
        $same = $this->target()->plan($this->record(['quantity' => '2']), $this->context(ImportMode::Plan));

        $this->assertSame(ImportAction::Skip, $skip->action);
        $this->assertSame(ImportAction::Update, $update->action);
        $this->assertSame(ImportAction::Unchanged, $same->action);
        $this->assertSame($before, $this->movements());
        $this->assertSame('2.000', $this->level());
    }

    private function barcode(string $barcode): void
    {
        DB::table('catalog_product_barcodes')->insert([
            'tenant_id' => $this->tenantId,
            'product_id' => $this->productId,
            'barcode' => $barcode,
            'barcode_key' => str_pad($barcode, 14, '0', STR_PAD_LEFT),
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_a_row_with_only_a_barcode_finds_the_product_by_barcode(): void
    {
        $this->barcode('5998000000012');

        $result = $this->apply(['sku' => null, 'barcode' => '5998000000012']);

        $this->assertSame(ImportOutcome::Created, $result->outcome);
        $this->assertSame('5.000', $this->level());

        $unknown = $this->target()->plan($this->record(['sku' => null, 'barcode' => '5998000000029']), $this->context(ImportMode::Plan));
        $this->assertSame(['unknown_product'], $this->codes($unknown->issues));
        $this->assertSame('barcode', $unknown->issues[0]->field);
    }

    public function test_the_sku_wins_over_the_barcode_and_a_row_with_neither_is_invalid(): void
    {
        $this->barcode('5998000000012');
        [, $otherSku] = $this->createProduct($this->tenantId, 'SKU-2', 'Tea');

        $plan = $this->target()->plan($this->record(['sku' => $otherSku, 'barcode' => '5998000000012']), $this->context(ImportMode::Plan));
        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertSame('stock:'.$this->location->id.':'.DB::table('catalog_products')->where('sku', 'SKU-2')->value('id'), $plan->key);

        $none = $this->target()->plan($this->record(['sku' => null, 'barcode' => null]), $this->context(ImportMode::Plan));
        $this->assertSame(ImportAction::Invalid, $none->action);
        $this->assertSame(['required_missing'], $this->codes($none->issues));
    }

    public function test_the_barcode_of_another_tenant_is_unknown(): void
    {
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        [$theirProduct] = $this->createProduct($otherTenantId, 'THEIR-SKU');
        DB::table('catalog_product_barcodes')->insert([
            'tenant_id' => $otherTenantId,
            'product_id' => $theirProduct,
            'barcode' => '5998000000036',
            'barcode_key' => '05998000000036',
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actAsTenant($this->tenantId);

        $plan = $this->target()->plan($this->record(['sku' => null, 'barcode' => '5998000000036']), $this->context(ImportMode::Plan));

        $this->assertSame(['unknown_product'], $this->codes($plan->issues));
    }

    public function test_the_chosen_location_applies_to_rows_without_a_location_cell_and_never_warns(): void
    {
        $other = $this->createLocation($this->tenantId, ['code' => 'WH', 'name' => 'Warehouse']);

        $none = $this->target()->plan($this->record(['location' => null]), $this->context(ImportMode::Plan));
        $this->assertSame(['location_required'], $this->codes($none->issues));

        $chosen = $this->context(ImportMode::Apply, ['default_location' => (string) $other->id]);
        $plan = $this->target()->plan($this->record(['location' => null]), $this->context(ImportMode::Plan, ['default_location' => (string) $other->id]));
        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertNotContains('default_location_used', $this->codes($plan->issues));

        $this->target()->apply($this->record(['location' => null]), $chosen);
        $this->assertSame(1, DB::table('inventory_stock_levels')->where('location_id', $other->id)->where('product_id', $this->productId)->count());
        $this->assertSame(0, DB::table('inventory_stock_levels')->where('location_id', $this->location->id)->count());

        $explicit = $this->target()->plan($this->record(['location' => 'MAIN']), $this->context(ImportMode::Plan, ['default_location' => (string) $other->id]));
        $this->assertSame('stock:'.$this->location->id.':'.$this->productId, $explicit->key);
    }

    public function test_a_chosen_location_that_is_inactive_or_foreign_is_rejected(): void
    {
        $closed = $this->createLocation($this->tenantId, ['code' => 'OLD', 'name' => 'Closed', 'active' => false]);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $theirs = $this->createLocation($otherTenantId, ['code' => 'THEIRS', 'name' => 'Other shop']);
        $this->actAsTenant($this->tenantId);

        $inactive = $this->target()->plan($this->record(['location' => null]), $this->context(ImportMode::Plan, ['default_location' => (string) $closed->id]));
        $foreign = $this->target()->plan($this->record(['location' => null]), $this->context(ImportMode::Plan, ['default_location' => (string) $theirs->id]));
        $garbage = $this->target()->plan($this->record(['location' => null]), $this->context(ImportMode::Plan, ['default_location' => 'abc']));

        $this->assertSame(['location_inactive'], $this->codes($inactive->issues));
        $this->assertSame(['unknown_location'], $this->codes($foreign->issues));
        $this->assertSame(ImportAction::Create, $garbage->action);
    }

    public function test_the_location_option_lists_only_the_active_locations_of_the_tenant(): void
    {
        $this->createLocation($this->tenantId, ['code' => 'OLD', 'name' => 'Closed', 'active' => false]);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->createLocation($otherTenantId, ['code' => 'THEIRS', 'name' => 'Other shop']);
        $this->actAsTenant($this->tenantId);

        $option = collect($this->target()->options())->firstWhere('key', 'default_location');

        $this->assertNotNull($option);
        $this->assertSame(['', (string) $this->location->id], $option->values);
        $this->assertSame('', $option->default);
        $this->assertContains('Main shop', $option->valueLabelKeys);
    }
}

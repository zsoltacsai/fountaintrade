<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportResult;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Manufacturing\Import\BomImportTarget;
use FountainTrade\Manufacturing\Import\DecimalParser;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BomImportTargetTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('manufacturing.boms');
        $this->enableFeature('import.boms');
        [$this->tenantId, $this->user] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->createProduct($this->tenantId, 'BREAD', 'finished_good');
        $this->createProduct($this->tenantId, 'ROLL', 'finished_good');
        $this->createProduct($this->tenantId, 'FLOUR');
        $this->createProduct($this->tenantId, 'WATER');
        $this->createProduct($this->tenantId, 'OLD', 'raw_material', true);
    }

    public function test_the_target_declares_its_contract_and_is_registered(): void
    {
        $target = $this->target();

        $this->assertSame('boms', $target->key());
        $this->assertSame('manufacturing', $target->module());
        $this->assertSame('manufacturing.boms.manage', $target->requiredPermission());
        $this->assertSame('import.boms', $target->featureFlag());
        $this->assertSame([['output_sku', 'component_sku']], $target->naturalKeys());
        $this->assertSame(['output_sku', 'output_quantity', 'component_sku', 'quantity', 'loss_percent'], array_map(static fn ($field): string => $field->key, $target->fields()));
        $this->assertContains($target, iterator_to_array($this->app->tagged(ImportTarget::TAG), false));
    }

    public function test_rows_of_one_product_join_a_single_draft_that_is_never_activated(): void
    {
        $first = $this->apply(['quantity' => '2,5', 'loss_percent' => '4.5']);
        $second = $this->apply(['component_sku' => 'WATER', 'quantity' => '1']);

        $this->assertSame(ImportOutcome::Created, $first->outcome);
        $this->assertSame(ImportOutcome::Updated, $second->outcome);
        $this->assertSame($first->entityId, $second->entityId);
        $this->assertSame(1, DB::table('manufacturing_boms')->count());
        $this->assertSame('draft', DB::table('manufacturing_boms')->value('status'));
        $this->assertSame(7, (int) DB::table('manufacturing_boms')->value('import_run_id'));
        $this->assertSame(['1' => '2.500', '2' => '1.000'], DB::table('manufacturing_bom_lines')->orderBy('line_no')->pluck('quantity', 'line_no')->all());
        $this->assertSame(450, (int) DB::table('manufacturing_bom_lines')->where('line_no', 1)->value('loss_basis_points'));
    }

    public function test_the_plan_creates_nothing_and_reports_the_problems_of_each_row(): void
    {
        $plan = $this->target()->plan($this->record(), $this->context(ImportMode::Plan));
        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertSame(0, DB::table('manufacturing_boms')->count());

        $cases = [
            [['output_sku' => 'NOPE'], 'unknown_product'],
            [['component_sku' => 'NOPE'], 'unknown_product'],
            [['component_sku' => 'OLD'], 'product_archived'],
            [['component_sku' => 'BREAD'], 'self_component'],
            [['quantity' => '0'], 'quantity_not_positive'],
            [['quantity' => '1.2345'], 'quantity_precision'],
            [['quantity' => 'abc'], 'invalid_value'],
            [['quantity' => ''], 'required_missing'],
            [['loss_percent' => '100'], 'loss_out_of_range'],
            [['output_sku' => ''], 'required_missing'],
        ];

        foreach ($cases as [$values, $code]) {
            $result = $this->target()->plan($this->record($values), $this->context(ImportMode::Plan));

            $this->assertSame(ImportAction::Invalid, $result->action, $code);
            $this->assertContains($code, array_map(static fn (ImportIssue $issue): string => $issue->code, $result->issues));
        }
    }

    public function test_a_foreign_draft_a_mismatching_batch_and_a_repeated_component_are_refused_or_skipped(): void
    {
        $this->apply();

        $this->assertSame(ImportOutcome::Failed, $this->apply(['output_quantity' => '3', 'component_sku' => 'WATER'])->outcome);
        $this->assertSame(ImportOutcome::Unchanged, $this->apply()->outcome);
        $this->assertSame(ImportOutcome::Skipped, $this->apply(['quantity' => '9'])->outcome);
        $this->assertSame(ImportOutcome::Failed, $this->apply(['component_sku' => 'WATER'], 8)->outcome);
        $this->assertSame(1, DB::table('manufacturing_bom_lines')->count());
    }

    public function test_an_active_bom_gets_a_new_draft_version_with_a_warning(): void
    {
        $this->apply();
        $bom = (int) DB::table('manufacturing_boms')->value('id');
        $this->actingAs($this->user)->postJson(route('manufacturing.boms.activate', $bom))->assertOk();

        $plan = $this->target()->plan($this->record(['component_sku' => 'WATER']), $this->context(ImportMode::Plan, runId: 9));
        $this->assertContains('new_version_of_active', array_map(static fn (ImportIssue $issue): string => $issue->code, $plan->issues));

        $this->assertSame(ImportOutcome::Created, $this->apply(['component_sku' => 'WATER'], 9)->outcome);
        $this->assertSame([1, 2], DB::table('manufacturing_boms')->orderBy('version')->pluck('version')->map(static fn (mixed $version): int => (int) $version)->all());
    }

    public function test_reverting_removes_the_lines_and_the_draft_created_by_the_run_and_spares_edited_ones(): void
    {
        $first = $this->apply();
        $second = $this->apply(['component_sku' => 'WATER']);

        $this->assertNotNull($second->change);
        $this->assertTrue($this->target()->revert($second->change, $this->context(ImportMode::Revert))->isReverted());
        $this->assertSame(1, DB::table('manufacturing_bom_lines')->count());

        DB::table('manufacturing_bom_lines')->update(['quantity' => '7.000']);
        $this->assertNotNull($first->change);
        $skipped = $this->target()->revert($first->change, $this->context(ImportMode::Revert));
        $this->assertFalse($skipped->isReverted());
        $this->assertSame('modified_since_import', $skipped->reason);

        DB::table('manufacturing_bom_lines')->update(['quantity' => '2.000']);
        $this->assertTrue($this->target()->revert($first->change, $this->context(ImportMode::Revert))->isReverted());
        $this->assertSame(0, DB::table('manufacturing_boms')->count());
    }

    public function test_an_activated_draft_is_not_reverted(): void
    {
        $result = $this->apply();
        $this->actingAs($this->user)->postJson(route('manufacturing.boms.activate', (int) $result->entityId))->assertOk();

        $this->assertNotNull($result->change);
        $this->assertSame('modified_since_import', $this->target()->revert($result->change, $this->context(ImportMode::Revert))->reason);
        $this->assertSame(1, DB::table('manufacturing_boms')->count());
    }

    public function test_the_fulfilment_option_and_the_tenant_scope_apply(): void
    {
        $this->apply(options: ['fulfilment' => 'assemble_on_sale']);
        $this->assertSame('assemble_on_sale', DB::table('manufacturing_boms')->value('fulfilment'));

        [$otherId, $other] = $this->tenantWithMember();
        $this->actAsTenant($otherId);
        $this->createProduct($otherId, 'BREAD', 'finished_good');
        $this->createProduct($otherId, 'FLOUR');
        $this->assertSame(ImportAction::Create, $this->target()->plan($this->record(), new ImportContext(11, $other->id, ImportMode::Plan))->action);
    }

    public function test_the_target_does_nothing_when_its_flag_is_switched_off_after_the_run_was_queued(): void
    {
        $first = $this->apply();
        $this->disableFeature('import.boms');

        $applied = $this->apply(['component_sku' => 'WATER']);
        $planned = $this->target()->plan($this->record(), $this->context(ImportMode::Plan));

        $this->assertSame(ImportOutcome::Failed, $applied->outcome);
        $this->assertSame(['import_unavailable'], array_map(static fn (ImportIssue $issue): string => $issue->code, $applied->issues));
        $this->assertSame(ImportAction::Invalid, $planned->action);
        $this->assertSame(1, DB::table('manufacturing_bom_lines')->count());
        $this->assertNotNull($first->change);
        $this->assertSame('not_permitted', $this->target()->revert($first->change, $this->context(ImportMode::Revert))->reason);
        $this->assertSame(1, DB::table('manufacturing_bom_lines')->count());
    }

    public function test_the_target_checks_the_permission_of_the_user_who_started_the_run(): void
    {
        $first = $this->apply();
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $asCashier = new ImportContext(7, $cashier->id, ImportMode::Apply);

        $denied = $this->target()->apply($this->record(['component_sku' => 'WATER']), $asCashier);
        $this->assertSame(ImportOutcome::Failed, $denied->outcome);
        $this->assertSame(['import_not_permitted'], array_map(static fn (ImportIssue $issue): string => $issue->code, $denied->issues));
        $this->assertSame(ImportOutcome::Failed, $this->target()->apply($this->record(['component_sku' => 'WATER']), new ImportContext(7, null, ImportMode::Apply))->outcome);
        $this->assertSame(ImportOutcome::Failed, $this->target()->apply($this->record(['component_sku' => 'WATER']), new ImportContext(7, 999_999, ImportMode::Apply))->outcome);
        $this->assertSame(ImportAction::Invalid, $this->target()->plan($this->record(), new ImportContext(7, $cashier->id, ImportMode::Plan))->action);
        $this->assertNotNull($first->change);
        $this->assertSame('not_permitted', $this->target()->revert($first->change, new ImportContext(7, $cashier->id, ImportMode::Revert))->reason);
        $this->assertSame(1, DB::table('manufacturing_bom_lines')->count());
    }

    public function test_the_decimal_parser_accepts_only_plain_decimals(): void
    {
        $this->assertSame(1500, DecimalParser::parse('1,5', 3)->scaled);
        $this->assertSame(2000, DecimalParser::parse(' 2 ', 3)->scaled);
        $this->assertSame(1050, DecimalParser::parse('10.5', 2)->scaled);
        $this->assertSame('invalid_value', DecimalParser::parse('1.000,5', 3)->error);
        $this->assertSame('invalid_value', DecimalParser::parse('-1', 3)->error);
        $this->assertSame('quantity_too_large', DecimalParser::parse('1234567890', 3)->error);
        $this->assertSame(1000, DecimalParser::parse('1.0000', 3)->scaled);
    }

    private function target(): BomImportTarget
    {
        return $this->app->make(BomImportTarget::class);
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function record(array $values = []): ImportRecord
    {
        return new ImportRecord(2, ['output_sku' => 'BREAD', 'component_sku' => 'FLOUR', 'quantity' => '2', ...$values]);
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
    private function apply(array $values = [], int $runId = 7, array $options = []): ImportResult
    {
        return $this->target()->apply($this->record($values), $this->context(ImportMode::Apply, $options, $runId));
    }
}

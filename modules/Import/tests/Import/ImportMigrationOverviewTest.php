<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Support\ImportStatus;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ImportMigrationOverviewTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();

        foreach (['import.products', 'import.suppliers', 'import.stock'] as $flag) {
            $this->enableFeature($flag);
        }

        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager, 'premium');
        $this->actAsTenant($this->tenantId);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeRun(string $target, ImportStatus $status, array $attributes = []): ImportRun
    {
        return ImportRun::query()->withoutGlobalScopes()->forceCreate([
            'tenant_id' => $this->tenantId,
            'target' => $target,
            'status' => $status->value,
            'locale' => 'en',
            'original_name' => $target.'-export.csv',
            'source_size' => 100,
            'source_sha256' => hash('sha256', $target.$status->value.random_int(1, PHP_INT_MAX)),
            'format' => 'csv',
            ...$attributes,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function overview(?User $user = null): array
    {
        /** @var array<string, mixed> $json */
        $json = $this->actingAs($user ?? $this->user)->getJson(route('import.migration.index'))->assertOk()->json();

        return $json;
    }

    /**
     * @param  array<string, mixed>  $overview
     * @return array<string, array<string, mixed>>
     */
    private function byTarget(array $overview): array
    {
        $steps = [];

        foreach ((array) $overview['steps'] as $step) {
            $steps[(string) $step['target']] = $step;
        }

        return $steps;
    }

    public function test_the_steps_follow_the_configured_order_and_the_first_one_is_next(): void
    {
        $overview = $this->overview();

        $this->assertSame(['suppliers', 'products', 'stock', 'customers'], array_column($overview['steps'], 'target'));
        $this->assertSame([true, false, false, false], array_column($overview['steps'], 'is_next'));
        $this->assertSame(array_fill(0, 4, 'not_started'), array_column($overview['steps'], 'state'));
        $this->assertFalse($overview['complete']);
        $this->assertTrue($overview['canRun']);
        $this->assertSame([(string) __('catalog::import.target')], $this->byTarget($overview)['stock']['waiting_for']);
        $this->assertSame([], $this->byTarget($overview)['products']['waiting_for']);
    }

    public function test_a_finished_run_marks_the_step_done_and_a_newer_draft_is_offered_for_the_next_step(): void
    {
        $this->makeRun('suppliers', ImportStatus::Completed, ['rows_total' => 12, 'rows_created' => 10, 'rows_updated' => 2, 'finished_at' => now()]);
        $products = $this->makeRun('products', ImportStatus::Completed, ['rows_total' => 50, 'rows_created' => 40, 'rows_unchanged' => 8, 'rows_skipped' => 1, 'rows_profile_skipped' => 1, 'rows_warning' => 3, 'finished_at' => now()]);
        $draft = $this->makeRun('stock', ImportStatus::DryRunDone);

        $steps = $this->byTarget($this->overview());

        $this->assertSame('done', $steps['suppliers']['state']);
        $this->assertSame('done', $steps['products']['state']);
        $this->assertSame($products->id, $steps['products']['last_run']['id']);
        $this->assertSame(40, $steps['products']['last_run']['rows']['created']);
        $this->assertSame(1, $steps['products']['last_run']['rows']['profile_skipped']);
        $this->assertSame(3, $steps['products']['last_run']['rows']['warning']);
        $this->assertFalse($steps['products']['is_next']);

        $this->assertSame('not_started', $steps['stock']['state']);
        $this->assertTrue($steps['stock']['is_next']);
        $this->assertSame([], $steps['stock']['waiting_for']);
        $this->assertSame($draft->id, $steps['stock']['draft_run']['id']);
        $this->assertNull($steps['stock']['last_run']);
    }

    /**
     * @return iterable<string, array{ImportStatus, string, bool}>
     */
    public static function statuses(): iterable
    {
        yield 'completed' => [ImportStatus::Completed, 'done', true];
        yield 'completed with errors' => [ImportStatus::CompletedWithErrors, 'done_with_errors', true];
        yield 'failed' => [ImportStatus::Failed, 'needs_attention', true];
        yield 'cancelled' => [ImportStatus::Cancelled, 'needs_attention', true];
        yield 'partially reverted' => [ImportStatus::PartiallyReverted, 'needs_attention', true];
        yield 'reverted' => [ImportStatus::Reverted, 'reverted', true];
        yield 'queued' => [ImportStatus::Queued, 'in_progress', true];
        yield 'running' => [ImportStatus::Running, 'in_progress', true];
        yield 'reverting' => [ImportStatus::Reverting, 'in_progress', true];
        yield 'uploaded draft' => [ImportStatus::Uploaded, 'not_started', false];
        yield 'validated draft' => [ImportStatus::Validated, 'not_started', false];
        yield 'validation failed draft' => [ImportStatus::ValidationFailed, 'not_started', false];
        yield 'dry running draft' => [ImportStatus::DryRunning, 'not_started', false];
        yield 'expired draft' => [ImportStatus::Expired, 'not_started', false];
    }

    #[DataProvider('statuses')]
    public function test_the_step_state_follows_the_latest_applied_run(ImportStatus $status, string $state, bool $applied): void
    {
        $run = $this->makeRun('customers', $status, ['heartbeat_at' => now()]);

        $step = $this->byTarget($this->overview())['customers'];

        $this->assertSame($state, $step['state']);
        $this->assertSame($applied ? $run->id : null, $step['last_run']['id'] ?? null);
        $this->assertSame(! $applied && $status !== ImportStatus::Expired ? $run->id : null, $step['draft_run']['id'] ?? null);
    }

    public function test_a_stalled_running_import_needs_attention(): void
    {
        $this->makeRun('customers', ImportStatus::Running, ['heartbeat_at' => now()->subHour()]);

        $this->assertSame('needs_attention', $this->byTarget($this->overview())['customers']['state']);
    }

    public function test_the_newest_applied_run_decides_and_an_older_draft_is_ignored(): void
    {
        $this->makeRun('products', ImportStatus::Uploaded);
        $this->makeRun('products', ImportStatus::Completed);
        $latest = $this->makeRun('products', ImportStatus::Reverted);

        $step = $this->byTarget($this->overview())['products'];

        $this->assertSame('reverted', $step['state']);
        $this->assertSame($latest->id, $step['last_run']['id']);
        $this->assertNull($step['draft_run']);
    }

    public function test_stock_waits_for_the_products_until_they_are_done_even_with_failed_rows(): void
    {
        $this->makeRun('products', ImportStatus::Failed);
        $this->assertNotSame([], $this->byTarget($this->overview())['stock']['waiting_for']);

        $this->makeRun('products', ImportStatus::CompletedWithErrors, ['rows_failed' => 2]);
        $this->assertSame([], $this->byTarget($this->overview())['stock']['waiting_for']);
    }

    public function test_the_overview_is_complete_when_every_step_is_done(): void
    {
        foreach (['suppliers', 'products', 'stock', 'customers'] as $target) {
            $this->makeRun($target, ImportStatus::Completed);
        }

        $overview = $this->overview();

        $this->assertTrue($overview['complete']);
        $this->assertNotContains(true, array_column($overview['steps'], 'is_next'));
    }

    public function test_only_the_targets_the_member_can_import_are_listed(): void
    {
        $this->disableFeature('import.stock');

        $this->assertSame(['suppliers', 'products', 'customers'], array_column($this->overview()['steps'], 'target'));

        $importer = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Importer', ['import.view', 'import.run', 'customers.manage']));

        $this->assertSame(['customers'], array_column($this->overview($importer)['steps'], 'target'));
    }

    public function test_a_step_does_not_wait_for_a_target_the_member_cannot_see(): void
    {
        $member = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Stock importer', ['import.view', 'import.run', 'inventory.stock.manage']));

        $steps = $this->byTarget($this->overview($member));

        $this->assertSame(['stock'], array_keys($steps));
        $this->assertSame([], $steps['stock']['waiting_for']);
    }

    public function test_a_viewer_without_the_run_permission_sees_the_overview_but_no_upload(): void
    {
        $viewer = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Viewer', ['import.view', 'customers.manage']));

        $this->assertFalse($this->overview($viewer)['canRun']);
    }

    public function test_another_tenants_runs_are_not_counted(): void
    {
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager, 'premium');

        DB::table('import_runs')->insert([
            'tenant_id' => $otherTenantId,
            'target' => 'customers',
            'status' => ImportStatus::Completed->value,
            'locale' => 'en',
            'original_name' => 'other.csv',
            'source_size' => 10,
            'source_sha256' => str_repeat('b', 64),
            'format' => 'csv',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame('not_started', $this->byTarget($this->overview())['customers']['state']);
    }

    public function test_cashiers_and_accountants_cannot_open_the_overview_or_the_report(): void
    {
        foreach ([SystemRole::Cashier, SystemRole::Accountant] as $role) {
            $member = $this->memberOf($this->tenantId, $role);

            $this->actingAs($member)->getJson(route('import.migration.index'))->assertForbidden();
            $this->actingAs($member)->get(route('import.migration.report'))->assertForbidden();
        }
    }

    public function test_a_viewer_without_any_visible_target_gets_an_empty_json_overview_with_run_disabled(): void
    {
        $viewer = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Bare viewer', ['import.view']));

        $overview = $this->overview($viewer);

        $this->assertSame([], $overview['steps']);
        $this->assertFalse($overview['complete']);
        $this->assertFalse($overview['canRun']);
    }

    public function test_the_report_of_a_viewer_without_any_visible_target_is_the_header_row_only(): void
    {
        $viewer = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Bare viewer', ['import.view']));

        $response = $this->actingAs($viewer)->get(route('import.migration.report'));
        $response->assertOk();
        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $lines = array_values(array_filter(explode("\n", trim(substr($content, 3)))));
        $this->assertCount(1, $lines);
        $this->assertCount(19, str_getcsv($lines[0], ';', '"', ''));
        $this->assertSame((string) __('import::import.migration.report.step'), str_getcsv($lines[0], ';', '"', '')[0]);
    }

    public function test_the_pages_are_hidden_while_no_target_flag_is_active(): void
    {
        foreach (['import.customers', 'import.products', 'import.suppliers', 'import.stock'] as $flag) {
            $this->disableFeature($flag);
        }

        $this->actingAs($this->user)->getJson(route('import.migration.index'))->assertNotFound();
        $this->actingAs($this->user)->get(route('import.migration.report'))->assertNotFound();
    }

    public function test_the_page_is_rendered_through_inertia(): void
    {
        $this->actingAs($this->user)
            ->get(route('import.migration.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('import/Migration')
                ->has('steps', 4)
                ->where('complete', false)
                ->where('canRun', true));
    }

    public function test_the_upload_page_preselects_a_visible_target_only(): void
    {
        $this->actingAs($this->user)
            ->get(route('import.index', ['target' => 'suppliers']))
            ->assertInertia(fn (Assert $page) => $page->component('import/Index')->where('initialTarget', 'suppliers'));

        $this->actingAs($this->user)
            ->get(route('import.index', ['target' => 'nonexistent']))
            ->assertInertia(fn (Assert $page) => $page->where('initialTarget', null));
    }

    public function test_the_report_lists_every_step_with_counters_and_no_file_content_or_name(): void
    {
        $this->makeRun('products', ImportStatus::CompletedWithErrors, [
            'original_name' => 'secret-customer-list.csv',
            'profile' => 'jutasoft_stock_list',
            'format' => 'xlsx',
            'rows_total' => 9,
            'rows_created' => 5,
            'rows_updated' => 1,
            'rows_unchanged' => 1,
            'rows_skipped' => 0,
            'rows_profile_skipped' => 1,
            'rows_failed' => 1,
            'rows_warning' => 2,
            'source_sha256' => str_repeat('a', 64),
            'finished_at' => '2026-12-09 10:00:00',
        ]);

        $response = $this->actingAs($this->user)->get(route('import.migration.report'));
        $response->assertOk();
        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringNotContainsString('secret-customer-list', $content);

        $lines = array_values(array_filter(explode("\n", trim(substr($content, 3)))));
        $this->assertCount(5, $lines);

        $columns = str_getcsv($lines[0], ';', '"', '');
        $this->assertCount(19, $columns);
        $this->assertSame((string) __('import::import.migration.report.step'), $columns[0]);

        $products = str_getcsv($lines[2], ';', '"', '');
        $this->assertSame('2', $products[0]);
        $this->assertSame((string) __('catalog::import.target'), $products[1]);
        $this->assertSame((string) __('import::import.migration.states.done_with_errors'), $products[2]);
        $this->assertSame('jutasoft_stock_list', $products[5]);
        $this->assertSame('xlsx', $products[6]);
        $this->assertSame(['9', '5', '1', '1', '0', '1', '1', '2', '0', '0'], array_slice($products, 8, 10));
        $this->assertSame(str_repeat('a', 64), $products[18]);

        $suppliers = str_getcsv($lines[1], ';', '"', '');
        $this->assertSame((string) __('import::import.migration.states.not_started'), $suppliers[2]);
        $this->assertSame(array_fill(0, 16, ''), array_slice($suppliers, 3));
    }

    public function test_a_real_import_shows_up_as_done_with_its_counters(): void
    {
        $run = $this->uploadedRun($this->user, "name;email\nMigration customer;migration@example.com\n");
        $this->saveMapping($this->user, $run, ['name' => 0, 'email' => 1])->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();

        $step = $this->byTarget($this->overview())['customers'];

        $this->assertSame('done', $step['state']);
        $this->assertSame($run->id, $step['last_run']['id']);
        $this->assertSame(1, $step['last_run']['rows']['created']);
        $this->assertNull($step['draft_run']);
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ImportRevertBrowserFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        $this->enableFeature('import.undo');
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
    }

    private function importedThroughThePages(): ImportRun
    {
        $upload = $this->actingAs($this->user)->post(route('import.runs.store'), [
            'target' => 'customers',
            'file' => $this->csvFile("name;email\nAnna;anna@example.test\nBéla;bela@example.test\nCili;cili@example.test\n"),
        ]);
        $upload->assertRedirect();

        $run = ImportRun::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(route('import.runs.show', ['run' => $run->id]), $upload->headers->get('Location'));

        $this->saveMapping($this->user, $run, ['name' => 0, 'email' => 1])->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();

        return $run->refresh();
    }

    private function customerCount(): int
    {
        return DB::table('customers_customers')->where('tenant_id', $this->tenantId)->count();
    }

    public function test_the_run_page_offers_the_undo_and_the_page_post_reverts_and_redirects_back(): void
    {
        $run = $this->importedThroughThePages();
        $this->assertSame(3, $this->customerCount());

        $this->actingAs($this->user)->get(route('import.runs.show', ['run' => $run->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('import/Run')
                ->where('run.status', 'completed')
                ->where('revert.enabled', true)
                ->where('revert.available', true)
                ->where('revert.pending', 3));

        $this->actingAs($this->user)->withHeaders(['X-Inertia' => 'true'])->post(route('import.runs.revert', ['run' => $run->id]))
            ->assertRedirect(route('import.runs.show', ['run' => $run->id]));

        $this->assertSame(0, $this->customerCount());

        $this->actingAs($this->user)->get(route('import.runs.show', ['run' => $run->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('import/Run')
                ->where('run.status', 'reverted')
                ->where('revert.available', false)
                ->where('revert.pending', 0)
                ->where('revert.reverted', 3)
                ->where('revert.skipped', 0));

        $this->actingAs($this->user)->withHeaders(['X-Inertia' => 'true'])->post(route('import.runs.revert', ['run' => $run->id]))->assertSessionHasErrors('import');
    }

    public function test_a_partial_revert_lists_the_skipped_rows_on_the_page_and_in_the_report(): void
    {
        $run = $this->importedThroughThePages();
        DB::table('customers_customers')->where('email', 'bela@example.test')->update(['city' => 'Edited later']);

        $this->actingAs($this->user)->post(route('import.runs.revert', ['run' => $run->id]))->assertRedirect(route('import.runs.show', ['run' => $run->id]));

        $this->assertSame(1, $this->customerCount());

        $this->actingAs($this->user)->get(route('import.runs.show', ['run' => $run->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('run.status', 'partially_reverted')
                ->where('revert.reverted', 2)
                ->where('revert.skipped', 1)
                ->where('revert.reasons.0.code', 'modified_since_import')
                ->where('revert.skipped_rows.0.reason', 'modified_since_import'));

        $report = $this->actingAs($this->user)->get(route('import.runs.revert-report', ['run' => $run->id]))->assertOk();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $report->streamedContent());
        $this->assertStringContainsString('modified_since_import', $report->streamedContent());
    }

    public function test_the_page_does_not_offer_the_undo_to_a_member_without_the_permission_or_while_the_flag_is_off(): void
    {
        $run = $this->importedThroughThePages();

        $viewer = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Viewer', ['import.view']));
        $this->actingAs($viewer)->get(route('import.runs.show', ['run' => $run->id]))
            ->assertInertia(fn (Assert $page) => $page->where('revert.available', false));
        $this->actingAs($viewer)->post(route('import.runs.revert', ['run' => $run->id]))->assertForbidden();

        $this->disableFeature('import.undo');
        $this->actingAs($this->user)->get(route('import.runs.show', ['run' => $run->id]))
            ->assertInertia(fn (Assert $page) => $page->where('revert.enabled', false)->where('revert.available', false));
        $this->actingAs($this->user)->post(route('import.runs.revert', ['run' => $run->id]))->assertNotFound();
        $this->assertSame(3, $this->customerCount());
    }
}

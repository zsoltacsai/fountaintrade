<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ImportTemplatesFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
    }

    /**
     * @param  array<string, int>  $mapping
     * @param  array<string, string>  $options
     */
    private function mappedRun(string $csv, array $mapping, array $options = []): ImportRun
    {
        $run = $this->uploadedRun($this->user, $csv);

        $this->saveMapping($this->user, $run, $mapping, $options)->assertOk();

        return $run->refresh();
    }

    private function saveTemplate(ImportRun $run, string $name): int
    {
        $response = $this->actingAs($this->user)->postJson(route('import.templates.store'), ['run_id' => $run->id, 'name' => $name]);
        $response->assertCreated();

        return (int) $response->json('template.id');
    }

    public function test_a_saved_mapping_is_matched_by_header_name_on_a_file_with_moved_columns(): void
    {
        $run = $this->mappedRun("Partner;Mail;Phone\nAnna;anna@example.test;111\n", ['name' => 0, 'email' => 1, 'phone' => 2], ['on_existing' => 'skip']);
        $id = $this->saveTemplate($run, 'Partner export');

        $next = $this->uploadedRun($this->user, "Phone;Extra;Mail;Partner\n222;x;bela@example.test;Bela\n");
        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $next->id, 'template' => $id]))->assertOk();

        $this->assertSame(['name' => 3, 'email' => 2, 'phone' => 0], $show->json('suggested_mapping'));
        $this->assertSame('skip', $show->json('suggested_options.on_existing'));
        $this->assertSame($id, $show->json('applied_template'));
        $this->assertSame(['Partner export'], array_column($show->json('templates'), 'name'));

        $plain = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $next->id]))->assertOk();
        $this->assertNull($plain->json('applied_template'));
    }

    public function test_saving_with_the_same_name_replaces_the_template_and_names_are_case_insensitive(): void
    {
        $first = $this->mappedRun("Partner;Mail\nAnna;anna@example.test\n", ['name' => 0, 'email' => 1]);
        $id = $this->saveTemplate($first, 'Weekly');

        $second = $this->mappedRun("Partner;Mail;Phone\nAnna;anna@example.test;1\n", ['name' => 0, 'phone' => 2]);
        $this->assertSame($id, $this->saveTemplate($second, 'WEEKLY'));

        $this->assertSame(1, DB::table('import_templates')->where('tenant_id', $this->tenantId)->count());
        $this->assertSame(['name' => 'Partner', 'phone' => 'Phone'], json_decode((string) DB::table('import_templates')->value('mapping'), true));

        $list = $this->actingAs($this->user)->getJson(route('import.templates.index', ['target' => 'customers']))->assertOk();
        $this->assertCount(1, $list->json('templates'));
    }

    public function test_the_template_count_is_limited_and_an_unmapped_run_cannot_be_saved(): void
    {
        $run = $this->mappedRun("Partner;Mail\nAnna;anna@example.test\n", ['name' => 0, 'email' => 1]);

        config()->set('import.max_templates', 1);
        $this->saveTemplate($run, 'One');
        $this->actingAs($this->user)->postJson(route('import.templates.store'), ['run_id' => $run->id, 'name' => 'Two'])->assertStatus(422)->assertJsonValidationErrors('template');
        $this->saveTemplate($run, 'one');

        $unmapped = $this->uploadedRun($this->user, "Partner;Mail\nBela;bela@example.test\n");
        $this->actingAs($this->user)->postJson(route('import.templates.store'), ['run_id' => $unmapped->id, 'name' => 'Nope'])->assertStatus(422);
        $this->actingAs($this->user)->postJson(route('import.templates.store'), ['run_id' => $run->id, 'name' => "bad\x07name"])->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_a_blank_or_padded_template_name_is_validated_and_trimmed(): void
    {
        $run = $this->mappedRun("Partner;Mail\nAnna;anna@example.test\n", ['name' => 0, 'email' => 1]);

        foreach (['   ', "\u{00A0}\u{200B}", ''] as $blank) {
            $this->actingAs($this->user)->postJson(route('import.templates.store'), ['run_id' => $run->id, 'name' => $blank])->assertStatus(422)->assertJsonValidationErrors('name');
        }

        $this->saveTemplate($run, "  Padded name \u{00A0}");

        $this->assertSame('Padded name', DB::table('import_templates')->value('name'));
    }

    public function test_names_that_differ_only_by_accents_never_fail_with_a_server_error(): void
    {
        $run = $this->mappedRun("Partner;Mail\nAnna;anna@example.test\n", ['name' => 0, 'email' => 1]);

        $this->saveTemplate($run, 'Káva');
        $this->saveTemplate($run, 'Kava');

        $this->assertGreaterThanOrEqual(1, DB::table('import_templates')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_deleting_a_template_is_audited_and_isolated_between_tenants(): void
    {
        $run = $this->mappedRun("Partner;Mail\nAnna;anna@example.test\n", ['name' => 0, 'email' => 1]);
        $id = $this->saveTemplate($run, 'Mine');

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'import.template.saved')->count());

        [$otherTenantId, $stranger] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenantId);

        $this->actingAs($stranger)->deleteJson(route('import.templates.destroy', ['template' => $id]))->assertNotFound();
        $this->assertSame([], $this->actingAs($stranger)->getJson(route('import.templates.index', ['target' => 'customers']))->assertOk()->json('templates'));
        $this->actingAs($stranger)->postJson(route('import.templates.store'), ['run_id' => $run->id, 'name' => 'Steal'])->assertNotFound();

        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->user)->deleteJson(route('import.templates.destroy', ['template' => $id]))->assertOk();

        $this->assertSame(0, DB::table('import_templates')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'import.template.deleted')->count());
    }

    public function test_templates_follow_the_import_permissions_and_the_target_flag(): void
    {
        $run = $this->mappedRun("Partner;Mail\nAnna;anna@example.test\n", ['name' => 0, 'email' => 1]);
        $id = $this->saveTemplate($run, 'Mine');

        $cashier = $this->memberOf($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->getJson(route('import.templates.index', ['target' => 'customers']))->assertForbidden();
        $this->actingAs($cashier)->postJson(route('import.templates.store'), ['run_id' => $run->id, 'name' => 'X'])->assertForbidden();
        $this->actingAs($cashier)->deleteJson(route('import.templates.destroy', ['template' => $id]))->assertForbidden();

        $this->actingAs($this->user)->getJson(route('import.templates.index', ['target' => 'unknown']))->assertNotFound();

        $this->disableFeature('import.customers');
        $this->actingAs($this->user)->getJson(route('import.templates.index', ['target' => 'customers']))->assertNotFound();
    }
}

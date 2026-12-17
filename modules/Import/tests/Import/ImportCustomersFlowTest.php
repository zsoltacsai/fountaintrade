<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Customers\Events\CustomerCreated;
use FountainTrade\Import\Jobs\ProcessImportRun;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ImportCustomersFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private const array MAPPING = ['name' => 0, 'email' => 1, 'tax_number' => 2, 'city' => 3];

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
     * @param  array<string, string>  $options
     */
    private function validated(string $csv, array $options = []): ImportRun
    {
        $run = $this->uploadedRun($this->user, $csv);

        $this->saveMapping($this->user, $run, self::MAPPING, $options)->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();

        return $run->refresh();
    }

    private function start(ImportRun $run): void
    {
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();
    }

    private function fieldLabel(mixed $fields, string $key): string
    {
        foreach (is_array($fields) ? $fields : [] as $field) {
            if (is_array($field) && ($field['key'] ?? null) === $key) {
                return (string) ($field['label'] ?? '');
            }
        }

        return '';
    }

    private function csv(string ...$rows): string
    {
        return implode("\n", ['name;email;tax;city', ...$rows])."\n";
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function auditRows(string $action): array
    {
        return DB::table('core_audit_logs')->where('action', $action)->orderBy('id')->get()
            ->map(static fn (object $row): array => ['actor_id' => $row->actor_id, 'tenant_id' => $row->tenant_id, 'subject_id' => $row->subject_id, 'context' => json_decode((string) $row->context, true) ?: []])
            ->all();
    }

    private function customerCount(): int
    {
        return DB::table('customers_customers')->where('tenant_id', $this->tenantId)->count();
    }

    public function test_an_upload_is_stored_on_the_configured_import_disk(): void
    {
        Storage::fake('files');
        config(['import.disk' => 'files']);

        $run = $this->uploadedRun($this->user, $this->csv('Anna Kovács;anna@example.com;12345676-1-23;Győr'));

        Storage::disk('files')->assertExists("tenants/{$this->tenantId}/imports/{$run->id}/source.csv");
        Storage::disk('s3')->assertMissing("tenants/{$this->tenantId}/imports/{$run->id}/source.csv");
    }

    public function test_an_upload_is_stored_audited_and_offers_a_mapping(): void
    {
        $run = $this->uploadedRun($this->user, $this->csv('Anna Kovács;anna@example.com;12345676-1-23;Győr'));

        $this->assertSame('uploaded', $run->status->value);
        Storage::disk((string) config('import.disk'))->assertExists("tenants/{$this->tenantId}/imports/{$run->id}/source.csv");

        $created = $this->auditRows('import.run.created');
        $this->assertCount(1, $created);
        $this->assertSame($this->user->id, $created[0]['actor_id']);
        $this->assertSame($this->tenantId, $created[0]['tenant_id']);

        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
        $this->assertSame(['name', 'email', 'tax', 'city'], $show->json('preview.headers'));
        $this->assertSame(0, $show->json('suggested_mapping.name'));
        $this->assertSame(1, $show->json('suggested_mapping.email'));
    }

    public function test_validation_and_dry_run_leave_customers_events_and_audit_untouched(): void
    {
        $created = 0;
        Event::listen(CustomerCreated::class, static function () use (&$created): void {
            $created++;
        });

        $run = $this->validated($this->csv('Anna;anna@example.com;;Győr', 'Béla;bela@example.com;;Pécs'));

        $this->assertSame('validated', $run->status->value);
        $this->assertSame(2, $run->rows_created);

        $this->actingAs($this->user)->postJson(route('import.runs.dry-run', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('dry_run_done', $run->status->value);
        $this->assertSame(2, $run->rows_created);
        $this->assertSame(0, $this->customerCount());
        $this->assertSame(0, $created);
        $this->assertSame([], $this->auditRows('customers.customer.created'));
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'customers.%')->count());
    }

    public function test_apply_writes_through_the_customers_module_with_events_and_audit(): void
    {
        $runIds = [];
        Event::listen(CustomerCreated::class, static function (CustomerCreated $event) use (&$runIds): void {
            $runIds[] = $event->importRunId;
        });

        $run = $this->validated($this->csv('Anna;anna@example.com;12345676-1-23;Győr', 'Béla;;;Pécs'));
        $this->start($run);

        $run->refresh();
        $this->assertSame('completed_with_errors', $run->status->value);
        $this->assertSame(1, $run->rows_created);
        $this->assertSame(1, $run->rows_failed);

        $customer = DB::table('customers_customers')->where('name', 'Anna')->first();
        $this->assertNotNull($customer);
        $this->assertSame('12345676123', $customer->tax_number_key);
        $this->assertSame([$run->id], $runIds);

        $audit = $this->auditRows('customers.customer.created');
        $this->assertCount(1, $audit);
        $this->assertSame($this->user->id, $audit[0]['actor_id']);
        $this->assertSame($run->id, $audit[0]['context']['import_run_id'] ?? null);

        $this->assertCount(1, $this->auditRows('import.run.started'));
        $this->assertCount(1, $this->auditRows('import.run.completed'));
        $this->assertSame(1, DB::table('core_notifications')->where('notifiable_id', $this->user->id)->where('tenant_id', $this->tenantId)->count());
    }

    public function test_re_importing_the_same_file_changes_nothing_and_flags_the_previous_run(): void
    {
        $csv = $this->csv('Anna;anna@example.com;12345676-1-23;Győr', 'Béla;bela@example.com;;Pécs');
        $first = $this->validated($csv);
        $this->start($first);
        $this->assertSame(2, $this->customerCount());

        $second = $this->validated($csv);
        $this->start($second);

        $second->refresh();
        $this->assertSame('completed', $second->status->value);
        $this->assertSame(2, $second->rows_unchanged);
        $this->assertSame(0, $second->rows_created + $second->rows_updated);
        $this->assertSame(2, $this->customerCount());
        $this->assertCount(2, $this->auditRows('customers.customer.created'));
        $this->assertSame([], $this->auditRows('customers.customer.updated'));

        $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $second->id]))
            ->assertOk()
            ->assertJsonPath('previous_run.id', $first->id);
    }

    public function test_an_existing_customer_is_matched_by_the_normalized_tax_number(): void
    {
        $existing = $this->customer(['name' => 'Régi név', 'tax_number' => '12345676-1-23', 'tax_number_key' => '12345676123']);

        $run = $this->validated($this->csv('Új név;;12345676123;Győr'));
        $this->start($run);

        $run->refresh();
        $this->assertSame(1, $run->rows_updated);
        $this->assertSame(1, $this->customerCount());
        $this->assertSame('Új név', $this->customerValue($existing, 'name'));
        $this->assertSame('12345676-1-23', $this->customerValue($existing, 'tax_number'));
        $this->assertCount(1, $this->auditRows('customers.customer.updated'));
    }

    public function test_the_skip_option_leaves_existing_customers_alone(): void
    {
        $existing = $this->customer(['name' => 'Régi név', 'email' => 'anna@example.com']);

        $run = $this->validated($this->csv('Új név;anna@example.com;;Győr'), ['on_existing' => 'skip']);
        $this->start($run);

        $this->assertSame(1, $run->refresh()->rows_skipped);
        $this->assertSame('Régi név', $this->customerValue($existing, 'name'));
    }

    public function test_problems_are_described_as_sentences_with_the_row_and_the_field_label(): void
    {
        $run = $this->validated($this->csv('Jó Anna;anna@example.com;;Győr', ';empty@example.com;;Győr', 'Kulcs Nélkül;;;Győr'));

        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
        $nameLabel = $this->fieldLabel($show->json('fields'), 'name');
        $issues = [];

        foreach ($show->json('problems.data') as $problem) {
            foreach ($problem['issues'] as $issue) {
                $issues[$problem['row_number'].':'.$issue['code']] = $issue;
            }
        }

        $this->assertSame(__('import::import.sentences.required_missing', ['row' => 3, 'field' => $nameLabel]), $issues['3:required_missing']['sentence']);
        $this->assertStringContainsString('4', $issues['4:missing_key']['sentence']);
        $this->assertStringContainsString($issues['4:missing_key']['message'], $issues['4:missing_key']['sentence']);
    }

    public function test_the_problem_sentences_stay_in_the_language_of_the_run(): void
    {
        $this->user->forceFill(['locale' => 'hu'])->save();
        $run = $this->validated($this->csv(';empty@example.com;;Győr'));
        $run->forceFill(['locale' => 'en'])->save();

        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
        $issue = [];

        foreach ((array) $show->json('problems.data.0.issues') as $candidate) {
            if (is_array($candidate) && ($candidate['code'] ?? null) === 'required_missing') {
                $issue = $candidate;
            }
        }

        $englishLabel = (string) __('customers::import.fields.name', [], 'en');
        $hungarianLabel = (string) __('customers::import.fields.name', [], 'hu');

        $this->assertNotSame([], $issue);
        $this->assertSame(__('import::import.sentences.required_missing', ['row' => 2, 'field' => $englishLabel], 'en'), $issue['sentence']);
        $this->assertNotSame(__('import::import.sentences.required_missing', ['row' => 2, 'field' => $hungarianLabel], 'hu'), $issue['sentence']);
        $this->assertSame(__('import::issues.required_missing', [], 'en'), $issue['message']);
    }

    public function test_the_error_report_repeats_the_original_header_and_explains_each_row(): void
    {
        $run = $this->validated($this->csv(';empty@example.com;;Győr'));
        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
        $nameLabel = $this->fieldLabel($show->json('fields'), 'name');

        $content = $this->actingAs($this->user)->get(route('import.runs.errors', ['run' => $run->id]))->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", str_replace("\r", '', substr($content, 3)))));
        $header = str_getcsv($lines[0], ';', '"', '');
        $row = str_getcsv($lines[1], ';', '"', '');

        $this->assertSame(['name', 'email', 'tax', 'city'], array_slice($header, 5));
        $this->assertSame('2', $row[0]);
        $this->assertSame($nameLabel, $row[1]);
        $this->assertSame('required_missing', $row[2]);
        $this->assertSame(__('import::import.sentences.required_missing', ['row' => 2, 'field' => $nameLabel]), $row[3]);
        $this->assertSame('empty@example.com', $row[6]);
    }

    public function test_invalid_rows_are_reported_with_codes_and_never_written(): void
    {
        $run = $this->validated($this->csv(
            'Jó Anna;anna@example.com;;Győr',
            ';empty@example.com;;Győr',
            'Rossz Email;nem-email;;Győr',
            'Duplikált;anna@example.com;;Győr',
            'Kulcs Nélkül;;;Győr',
        ));

        $this->assertSame(4, $run->rows_failed);

        $problems = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->json('problems.data');
        $codes = [];

        foreach ($problems as $problem) {
            $codes[$problem['row_number']] = array_column($problem['issues'], 'code');
        }

        $this->assertContains('required_missing', $codes[3] ?? []);
        $this->assertContains('invalid_value', $codes[4] ?? []);
        $this->assertContains('duplicate_key_in_file', $codes[5] ?? []);
        $this->assertContains('missing_key', $codes[6] ?? []);

        $this->start($run);
        $this->assertSame(1, $this->customerCount());
    }

    public function test_require_clean_blocks_the_start_when_rows_fail(): void
    {
        $run = $this->validated($this->csv('Jó;anna@example.com;;Győr', 'Rossz;nem-email;;Győr'), ['error_policy' => 'require_clean']);

        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertUnprocessable();
        $this->assertSame(0, $this->customerCount());
    }

    public function test_changing_the_mapping_requires_a_new_validation_before_start(): void
    {
        $run = $this->validated($this->csv('Anna;anna@example.com;;Győr'));

        $this->saveMapping($this->user, $run, ['name' => 0, 'email' => 1])->assertOk();

        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertUnprocessable();
        $this->assertSame('mapped', $this->runStatus($run));
        $this->assertSame(0, $this->customerCount());
    }

    public function test_formula_like_values_are_flagged_and_neutralized_in_the_error_report(): void
    {
        $run = $this->validated($this->csv('=HYPERLINK("http://evil.test");ok@example.com;;Győr', '+36301234567;bad;;Győr'));

        $this->assertSame(1, $run->rows_warning);
        $this->assertSame(1, $run->rows_failed);

        $report = $this->actingAs($this->user)->get(route('import.runs.errors', ['run' => $run->id]));
        $report->assertOk();
        $content = $report->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString("'+36301234567", $content);
        $this->assertStringNotContainsString(';+36301234567', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
        $this->assertStringNotContainsString(';=HYPERLINK', $content);
    }

    public function test_a_windows_1250_semicolon_file_is_read_with_its_accents(): void
    {
        $content = "N\xE9v;E-mail;Ad\xF3sz\xE1m;V\xE1ros\nKov\xE1cs Kft.;kovacs@example.com;;Gy\xF5r\n";
        $run = $this->uploadedRun($this->user, $content);

        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
        $this->assertSame('Windows-1250', $show->json('preview.encoding'));
        $this->assertSame(['Név', 'E-mail', 'Adószám', 'Város'], $show->json('preview.headers'));
        $this->assertSame(0, $show->json('suggested_mapping.name'));
        $this->assertSame(2, $show->json('suggested_mapping.tax_number'));

        $this->saveMapping($this->user, $run, $show->json('suggested_mapping'))->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->start($run);

        $this->assertSame('Kovács Kft.', DB::table('customers_customers')->value('name'));
    }

    public function test_the_address_fallback_looks_past_the_first_fifty_same_named_customers(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $this->customer(['name' => 'Dup', 'city' => 'Other']);
        }
        $this->customer(['name' => 'Dup', 'city' => 'Target']);

        $run = $this->validated($this->csv('Dup;;;Target'), ['fallback_key' => 'on']);
        $this->start($run);

        $run->refresh();
        $this->assertSame(0, $run->rows_created);
        $this->assertSame(51, $this->customerCount());
    }

    public function test_resuming_a_failed_run_is_refused_while_another_run_of_the_target_is_active(): void
    {
        $failed = $this->validated($this->csv('A;a@example.com;;X'));
        $this->start($failed);
        ImportRun::withoutTenantScope()->whereKey($failed->id)->update(['status' => 'failed', 'finished_at' => now()]);

        $other = $this->validated($this->csv('B;b@example.com;;X'));
        ImportRun::withoutTenantScope()->whereKey($other->id)->update(['status' => 'running', 'phase' => 'apply', 'heartbeat_at' => now()]);

        $this->actingAs($this->user)->postJson(route('import.runs.resume', ['run' => $failed->id]))->assertUnprocessable()->assertJsonValidationErrors('import');
        $this->assertSame('failed', $this->runStatus($failed));

        ImportRun::withoutTenantScope()->whereKey($other->id)->update(['status' => 'completed']);

        $this->actingAs($this->user)->postJson(route('import.runs.resume', ['run' => $failed->id]))->assertOk();
        $this->assertSame('completed', $this->runStatus($failed));
    }

    public function test_the_mid_run_cancel_stops_at_the_next_chunk(): void
    {
        config(['import.chunk_size' => 1]);
        $run = $this->validated($this->csv('A;a@example.com;;X', 'B;b@example.com;;X', 'C;c@example.com;;X'));

        Event::listen(CustomerCreated::class, static function () use ($run): void {
            ImportRun::withoutTenantScope()->whereKey($run->id)->update(['cancel_requested_at' => now()]);
        });

        $this->start($run);

        $run->refresh();
        $this->assertSame('cancelled', $run->status->value);
        $this->assertSame(1, $run->rows_created);
        $this->assertSame(1, $this->customerCount());
        $this->assertCount(1, $this->auditRows('import.run.cancelled'));
    }

    public function test_a_restarted_job_skips_the_rows_it_already_finished(): void
    {
        $run = $this->validated($this->csv('A;a@example.com;;X', 'B;b@example.com;;X'));
        $this->start($run);
        $this->assertSame(2, $this->customerCount());

        ImportRun::withoutTenantScope()->whereKey($run->id)->update(['status' => 'queued', 'finished_at' => null]);
        ProcessImportRun::dispatchSync($this->tenantId, $run->id, 'apply');

        $run->refresh();
        $this->assertSame('completed', $run->status->value);
        $this->assertSame(2, $run->rows_created);
        $this->assertSame(2, $this->customerCount());
        $this->assertCount(2, $this->auditRows('customers.customer.created'));
    }

    public function test_no_cell_values_reach_the_ledger_or_the_import_audit(): void
    {
        $run = $this->validated($this->csv('Titkos Személy;titkos@example.com;98765434-1-11;Győr', 'Hibás Személy;nem-email;;Győr'));
        $this->start($run);

        $haystack = json_encode([
            DB::table('import_run_rows')->where('run_id', $run->id)->get()->all(),
            DB::table('core_audit_logs')->where('action', 'like', 'import.%')->get()->all(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        foreach (['Titkos Személy', 'titkos@example.com', '98765434', 'Hibás Személy', 'nem-email'] as $value) {
            $this->assertStringNotContainsString($value, $haystack);
        }
    }

    public function test_the_manual_file_deletion_is_audited_and_blocks_further_editing(): void
    {
        $run = $this->validated($this->csv('Anna;anna@example.com;;Győr'));

        $this->actingAs($this->user)->deleteJson(route('import.runs.file.destroy', ['run' => $run->id]))->assertOk();

        Storage::disk((string) config('import.disk'))->assertMissing("tenants/{$this->tenantId}/imports/{$run->id}/source.csv");
        $this->assertSame('manual', $this->auditRows('import.file.deleted')[0]['context']['reason'] ?? null);
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertUnprocessable();
    }

    public function test_the_prune_command_deletes_expired_files_and_old_ledger_rows(): void
    {
        $run = $this->validated($this->csv('Anna;anna@example.com;;Győr'));
        $this->start($run);

        ImportRun::withoutTenantScope()->whereKey($run->id)->update(['file_expires_at' => now()->subDay()]);
        DB::table('import_run_rows')->where('run_id', $run->id)->update(['created_at' => now()->subDays(91)]);

        $this->assertSame(0, Artisan::call('ft:import:prune'));

        $run->refresh();
        $this->assertNull($run->source_path);
        $this->assertNotNull($run->file_deleted_at);
        $this->assertSame('expired', $this->auditRows('import.file.deleted')[0]['context']['reason'] ?? null);
        $this->assertSame(0, DB::table('import_run_rows')->where('run_id', $run->id)->count());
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
            'country_code' => 'HU',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function customerValue(int $id, string $column): mixed
    {
        return DB::table('customers_customers')->where('id', $id)->value($column);
    }
}

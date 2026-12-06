<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use FountainTrade\Purchasing\Events\SupplierCreated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class ImportSuppliersFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private const array MAPPING = ['name' => 0, 'tax_number' => 1, 'email' => 2, 'city' => 3];

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        $this->enableFeature('import.suppliers');
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager, 'business');
        $this->actAsTenant($this->tenantId);
    }

    private function csv(string ...$rows): string
    {
        return implode("\n", ['name;tax;email;city', ...$rows])."\n";
    }

    /**
     * @param  array<string, string>  $options
     */
    private function validated(string $csv, array $options = []): ImportRun
    {
        $run = $this->uploadedRun($this->user, $csv, 'suppliers.csv', 'suppliers');

        $this->saveMapping($this->user, $run, self::MAPPING, $options)->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();

        return $run->refresh();
    }

    private function start(ImportRun $run): void
    {
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();
    }

    private function supplierCount(): int
    {
        return DB::table('purchasing_suppliers')->where('tenant_id', $this->tenantId)->count();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function supplier(array $attributes): int
    {
        return (int) DB::table('purchasing_suppliers')->insertGetId(array_merge([
            'tenant_id' => $this->tenantId,
            'name' => 'Existing',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function auditRows(string $action): array
    {
        return DB::table('core_audit_logs')->where('action', $action)->orderBy('id')->get()
            ->map(static fn (object $row): array => ['actor_id' => $row->actor_id, 'context' => json_decode((string) $row->context, true) ?: []])
            ->all();
    }

    public function test_the_supplier_target_is_listed_with_its_fields_and_a_sample_file(): void
    {
        $index = $this->actingAs($this->user)->getJson(route('import.index'))->assertOk();
        $targets = array_column((array) $index->json('targets'), null, 'key');

        $this->assertArrayHasKey('customers', $targets);
        $this->assertArrayHasKey('suppliers', $targets);
        $this->assertSame(__('purchasing::import.target'), $targets['suppliers']['label']);
        $this->assertContains('tax_number', array_column((array) $targets['suppliers']['fields'], 'key'));

        $this->actingAs($this->user)->get(route('import.sample', ['target' => 'suppliers']))->assertOk();
    }

    public function test_validation_and_dry_run_leave_suppliers_events_and_audit_untouched(): void
    {
        $created = 0;
        Event::listen(SupplierCreated::class, static function () use (&$created): void {
            $created++;
        });

        $run = $this->validated($this->csv('Alfa Kft.;12345678-1-23;alfa@example.com;Győr', 'Béta Bt.;;;Pécs'));

        $this->assertSame(2, $run->rows_created);

        $this->actingAs($this->user)->postJson(route('import.runs.dry-run', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('dry_run_done', $run->status->value);
        $this->assertSame(2, $run->rows_created);
        $this->assertSame(0, $this->supplierCount());
        $this->assertSame(0, $created);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'purchasing.%')->count());
    }

    public function test_apply_writes_through_the_purchasing_module_with_events_and_audit(): void
    {
        $runIds = [];
        Event::listen(SupplierCreated::class, static function (SupplierCreated $event) use (&$runIds): void {
            $runIds[] = $event->importRunId;
        });

        $run = $this->validated($this->csv('Alfa Kft.;12345678-1-23;alfa@example.com;Győr', 'Béta  Bt.;;BETA@example.com;Pécs'));
        $this->start($run);

        $run->refresh();
        $this->assertSame('completed', $run->status->value);
        $this->assertSame(2, $run->rows_created);
        $this->assertSame([$run->id, $run->id], $runIds);

        $alfa = DB::table('purchasing_suppliers')->where('name', 'Alfa Kft.')->first();
        $this->assertNotNull($alfa);
        $this->assertSame('12345678-1-23', $alfa->tax_number);
        $this->assertSame('12345678123', $alfa->tax_number_key);

        $beta = DB::table('purchasing_suppliers')->where('tenant_id', $this->tenantId)->where('city', 'Pécs')->first();
        $this->assertSame('Béta Bt.', $beta->name);
        $this->assertSame('beta@example.com', $beta->email);

        $audit = $this->auditRows('purchasing.supplier.created');
        $this->assertCount(2, $audit);
        $this->assertSame($this->user->id, $audit[0]['actor_id']);
        $this->assertSame($run->id, $audit[0]['context']['import_run_id'] ?? null);
    }

    public function test_re_importing_the_same_file_changes_nothing(): void
    {
        $csv = $this->csv('Alfa Kft.;12345678-1-23;alfa@example.com;Győr', 'Béta Bt.;;;Pécs');
        $this->start($this->validated($csv));
        $this->assertSame(2, $this->supplierCount());

        $second = $this->validated($csv);
        $this->start($second);

        $second->refresh();
        $this->assertSame(2, $second->rows_unchanged);
        $this->assertSame(0, $second->rows_created + $second->rows_updated);
        $this->assertSame(2, $this->supplierCount());
        $this->assertCount(2, $this->auditRows('purchasing.supplier.created'));
        $this->assertSame([], $this->auditRows('purchasing.supplier.updated'));
    }

    public function test_a_supplier_is_matched_by_the_normalized_tax_number(): void
    {
        $id = $this->supplier(['name' => 'Régi név', 'tax_number' => '12345678-1-23', 'tax_number_key' => '12345678123']);

        $run = $this->validated($this->csv('Új név;12345678123;;Győr'));
        $this->start($run);

        $this->assertSame(1, $run->refresh()->rows_updated);
        $this->assertSame(1, $this->supplierCount());
        $this->assertSame('Új név', DB::table('purchasing_suppliers')->where('id', $id)->value('name'));
        $this->assertSame('12345678-1-23', DB::table('purchasing_suppliers')->where('id', $id)->value('tax_number'));
        $this->assertCount(1, $this->auditRows('purchasing.supplier.updated'));
    }

    public function test_without_a_tax_number_the_supplier_is_matched_by_the_normalized_name(): void
    {
        $id = $this->supplier(['name' => 'Kovács Kft.']);
        $this->supplier(['name' => 'Kovacs Kft.']);

        $run = $this->validated($this->csv('  kovács   KFT. ;;kovacs@example.com;Győr'));
        $this->start($run);

        $run->refresh();
        $this->assertSame(1, $run->rows_updated);
        $this->assertSame(2, $this->supplierCount());
        $this->assertSame('Kovács Kft.', DB::table('purchasing_suppliers')->where('id', $id)->value('name'));
        $this->assertSame('kovacs@example.com', DB::table('purchasing_suppliers')->where('id', $id)->value('email'));
    }

    public function test_an_ambiguous_tax_number_or_name_fails_the_row_without_guessing(): void
    {
        $this->supplier(['name' => 'Twin A', 'tax_number' => '11111111-1-11', 'tax_number_key' => '11111111111']);
        $this->supplier(['name' => 'Twin B', 'tax_number' => '11111111111', 'tax_number_key' => '11111111111']);
        $this->supplier(['name' => 'Same Name']);
        $this->supplier(['name' => 'same name']);

        $run = $this->validated($this->csv('X;11111111-1-11;;Győr', 'Same Name;;;Győr'));

        $this->assertSame(2, $run->rows_failed);
        $this->start($run);
        $this->assertSame(4, $this->supplierCount());

        $problems = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->json('problems.data');
        $fields = [];

        foreach ($problems as $problem) {
            foreach ($problem['issues'] as $issue) {
                $fields[$issue['code']][] = $issue['field'];
            }
        }

        $this->assertSame(['tax_number', 'name'], $fields['ambiguous_match'] ?? []);
    }

    public function test_name_matching_pages_past_the_first_fifty_same_named_candidates(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $this->supplier(['name' => 'Düp Kft.']);
        }
        $target = $this->supplier(['name' => 'Dup Kft.']);

        $run = $this->validated($this->csv('dup  kft.;;;Győr'));
        $this->start($run);

        $run->refresh();
        $this->assertSame(0, $run->rows_created);
        $this->assertSame(1, $run->rows_updated);
        $this->assertSame(51, $this->supplierCount());
        $this->assertSame('Győr', DB::table('purchasing_suppliers')->where('id', $target)->value('city'));
    }

    public function test_the_skip_option_leaves_existing_suppliers_alone(): void
    {
        $id = $this->supplier(['name' => 'Régi', 'tax_number' => '12345678-1-23', 'tax_number_key' => '12345678123']);

        $run = $this->validated($this->csv('Új;12345678123;;Győr'), ['on_existing' => 'skip']);
        $this->start($run);

        $this->assertSame(1, $run->refresh()->rows_skipped);
        $this->assertSame('Régi', DB::table('purchasing_suppliers')->where('id', $id)->value('name'));
    }

    public function test_invalid_and_duplicate_rows_are_reported_with_codes_and_never_written(): void
    {
        $run = $this->validated($this->csv(
            'Jó Kft.;12345678-1-23;jo@example.com;Győr',
            ';22222222-2-22;;Győr',
            'Rossz Email;;nem-email;Győr',
            'Duplikált;12345678123;;Győr',
            'Jó  Kft.;;;Győr',
            'Jó Kft.;;;Győr',
        ));

        $problems = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->json('problems.data');
        $codes = [];

        foreach ($problems as $problem) {
            $codes[$problem['row_number']] = array_column($problem['issues'], 'code');
        }

        $this->assertContains('required_missing', $codes[3] ?? []);
        $this->assertContains('invalid_value', $codes[4] ?? []);
        $this->assertContains('duplicate_key_in_file', $codes[5] ?? []);
        $this->assertContains('duplicate_key_in_file', $codes[7] ?? []);

        $this->start($run);
        $this->assertSame(1, $this->supplierCount());
    }

    public function test_an_inactive_flag_column_and_clear_option_do_not_break_the_active_state(): void
    {
        $id = $this->supplier(['name' => 'Aktív Kft.', 'tax_number' => '12345678-1-23', 'tax_number_key' => '12345678123']);

        $run = $this->uploadedRun($this->user, "name;tax;active\nAktív Kft.;12345678123;\n", 'suppliers.csv', 'suppliers');
        $this->saveMapping($this->user, $run, ['name' => 0, 'tax_number' => 1, 'active' => 2], ['empty_value' => 'clear'])->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->start($run);

        $this->assertSame(1, (int) DB::table('purchasing_suppliers')->where('id', $id)->value('active'));
    }

    public function test_suppliers_of_another_tenant_are_neither_matched_nor_touched(): void
    {
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager, 'business');
        $foreign = (int) DB::table('purchasing_suppliers')->insertGetId([
            'tenant_id' => $otherTenant,
            'name' => 'Alfa Kft.',
            'tax_number' => '12345678-1-23',
            'tax_number_key' => '12345678123',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $run = $this->validated($this->csv('Alfa Kft.;12345678-1-23;;Győr'));
        $this->start($run);

        $this->assertSame(1, $run->refresh()->rows_created);
        $this->assertSame(1, $this->supplierCount());
        $this->assertNull(DB::table('purchasing_suppliers')->where('id', $foreign)->value('city'));
    }

    public function test_no_cell_values_reach_the_ledger_or_the_import_audit(): void
    {
        $run = $this->validated($this->csv('Titkos Kft.;98765432-1-11;titkos@example.com;Győr', 'Hibás Kft.;;nem-email;Győr'));
        $this->start($run);

        $haystack = json_encode([
            DB::table('import_run_rows')->where('run_id', $run->id)->get()->all(),
            DB::table('core_audit_logs')->where('action', 'like', 'import.%')->get()->all(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        foreach (['Titkos Kft.', 'titkos@example.com', '98765432', 'Hibás Kft.', 'nem-email'] as $value) {
            $this->assertStringNotContainsString($value, $haystack);
        }
    }
}

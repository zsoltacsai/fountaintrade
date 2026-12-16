<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Services\SourceFiles;
use FountainTrade\Import\Tests\Concerns\BuildsWorkbooks;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

final class ImportSpreadsheetFlowTest extends TestCase
{
    use BuildsWorkbooks;
    use InteractsWithImports;
    use RefreshDatabase;

    private const array MAPPING = ['name' => 0, 'email' => 1, 'tax_number' => 2, 'phone' => 3];

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkbooks();

        parent::tearDown();
    }

    /**
     * @return list<list<mixed>>
     */
    private function customerRows(): array
    {
        return [
            ['name', 'email', 'tax', 'phone'],
            ['Anna Kovács', 'anna@example.com', 12345676123.0, 36301234567.0],
            ['Béla Nagy', 'bela@example.com', '98765434-1-02', '+36 30 555 1234'],
            ['Cili Szabó', 'cili@example.com', null, 3612345.0],
        ];
    }

    private function uploadWorkbook(string $bytes, string $name): ImportRun
    {
        $response = $this->actingAs($this->user)->post(route('import.runs.store'), [
            'target' => 'customers',
            'file' => $this->csvFile($bytes, $name),
        ], ['Accept' => 'application/json']);

        $response->assertCreated();

        return ImportRun::query()->withoutGlobalScopes()->findOrFail((int) $response->json('run.id'));
    }

    /**
     * @return array<string, list<list<mixed>>>
     */
    private function twoSheets(): array
    {
        return ['Munka1' => [], 'Munka2' => $this->customerRows()];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formats(): iterable
    {
        yield 'xlsx' => ['xlsx'];
        yield 'xls' => ['xls'];
    }

    #[DataProvider('formats')]
    public function test_a_workbook_upload_is_stored_with_its_sheets_and_offers_a_mapping(string $format): void
    {
        $run = $this->uploadWorkbook($this->workbookBytes($this->twoSheets(), $format, [], false), 'customers.'.$format);

        $this->assertSame($format, $run->format);
        $this->assertNull($run->encoding);
        $this->assertNull($run->delimiter);
        $this->assertSame('Munka2', $run->sheet);
        $this->assertSame(['Munka1', 'Munka2'], array_column($run->sheets ?? [], 'name'));
        Storage::disk((string) config('import.disk'))->assertExists("tenants/{$this->tenantId}/imports/{$run->id}/source.{$format}");

        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
        $this->assertSame(['name', 'email', 'tax', 'phone'], $show->json('preview.headers'));
        $this->assertSame('Munka2', $show->json('preview.sheet'));
        $this->assertSame($format, $show->json('run.format'));
        $this->assertSame(0, $show->json('suggested_mapping.name'));
        $this->assertSame('12345676123', $show->json('preview.rows.0.2'));

        $run->refresh();
        $this->assertTrue(Cache::has(SourceFiles::verdictKey($run)));
        $this->assertStringContainsString($run->source_sha256, SourceFiles::verdictKey($run));
        $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
    }

    #[DataProvider('formats')]
    public function test_a_workbook_flows_through_validation_dry_run_and_import_with_barcode_style_warnings(string $format): void
    {
        $run = $this->uploadWorkbook($this->workbookBytes($this->twoSheets(), $format), 'customers.'.$format);

        $this->saveMapping($this->user, $run, self::MAPPING)->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('validated', $run->status->value);
        $this->assertSame(3, $run->rows_total);
        $this->assertSame(3, $run->rows_created);
        $this->assertSame(1, $run->rows_warning);

        $warning = DB::table('import_run_rows')->where('run_id', $run->id)->where('has_warning', true)->first();
        $this->assertSame(2, (int) $warning->row_number);
        $this->assertStringContainsString('possible_lost_leading_zeros', (string) $warning->issues);

        $this->actingAs($this->user)->postJson(route('import.runs.dry-run', ['run' => $run->id]))->assertOk();
        $this->assertSame(0, DB::table('customers_customers')->where('tenant_id', $this->tenantId)->count());

        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('completed', $run->status->value);
        $this->assertSame(3, $run->rows_created);

        $anna = DB::table('customers_customers')->where('name', 'Anna Kovács')->first();
        $this->assertNotNull($anna);
        $this->assertSame('12345676123', $anna->tax_number_key);
        $this->assertSame('36301234567', $anna->phone);
        $this->assertSame('+36 30 555 1234', DB::table('customers_customers')->where('name', 'Béla Nagy')->value('phone'));
    }

    public function test_the_sheet_can_be_chosen_and_changing_it_requires_a_new_validation(): void
    {
        $bytes = $this->workbookBytes([
            'First' => $this->customerRows(),
            'Second' => [['name', 'email', 'tax', 'phone'], ['Dóra Tóth', 'dora@example.com', '', '']],
        ]);
        $run = $this->uploadWorkbook($bytes, 'customers.xlsx');

        $this->assertSame('First', $run->sheet);
        $this->saveMapping($this->user, $run, self::MAPPING)->assertOk();
        $hash = $run->refresh()->mapping_hash;

        $preview = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id, 'sheet' => 'Second']))->assertOk();
        $this->assertSame('Second', $preview->json('preview.sheet'));
        $this->assertSame('Dóra Tóth', $preview->json('preview.rows.0.0'));

        $this->actingAs($this->user)->putJson(route('import.runs.mapping.update', ['run' => $run->id]), [
            'mapping' => self::MAPPING,
            'options' => [],
            'header_row' => 1,
            'sheet' => 'Second',
        ])->assertOk();

        $run->refresh();
        $this->assertSame('Second', $run->sheet);
        $this->assertNotSame($hash, $run->mapping_hash);

        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->assertSame(1, $run->refresh()->rows_total);
    }

    public function test_hidden_and_unknown_sheets_cannot_be_selected(): void
    {
        $bytes = $this->workbookBytes(['Open' => $this->customerRows(), 'Secret' => $this->customerRows()], 'xlsx', ['Secret']);
        $run = $this->uploadWorkbook($bytes, 'customers.xlsx');

        $this->assertSame(['Open'], array_column($run->sheets ?? [], 'name'));

        foreach (['Secret', 'Nope'] as $sheet) {
            $this->actingAs($this->user)->putJson(route('import.runs.mapping.update', ['run' => $run->id]), [
                'mapping' => self::MAPPING,
                'header_row' => 1,
                'sheet' => $sheet,
            ])->assertUnprocessable();
        }

        $this->assertSame('Open', $run->refresh()->sheet);
    }

    public function test_the_error_report_neutralises_formula_like_cells_from_a_workbook(): void
    {
        $bytes = $this->workbookBytes(['S' => [
            ['name', 'email', 'tax', 'phone'],
            ['=HYPERLINK("http://evil.example","x")', 'not-an-email', '', ''],
        ]]);
        $run = $this->uploadWorkbook($bytes, 'customers.xlsx');

        $this->saveMapping($this->user, $run, self::MAPPING)->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->assertSame(1, $run->refresh()->rows_failed);

        $report = $this->actingAs($this->user)->get(route('import.runs.errors', ['run' => $run->id]))->assertOk()->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $report);
        $this->assertStringNotContainsString(';=HYPERLINK', $report);
        $this->assertStringNotContainsString('"=HYPERLINK', $report);
    }

    public function test_a_formula_cell_imports_its_stored_result_with_a_warning(): void
    {
        $bytes = $this->workbookBytes(['S' => [
            ['name', 'email', 'tax', 'phone'],
            ['Anna', ['formula' => '="anna"&"@example.com"'], '', ''],
        ]]);
        $run = $this->uploadWorkbook($bytes, 'customers.xlsx');

        $this->saveMapping($this->user, $run, self::MAPPING)->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();

        $row = DB::table('import_run_rows')->where('run_id', $run->id)->first();
        $this->assertSame('created', $row->outcome);
        $this->assertStringContainsString('formula_cell', (string) $row->issues);
    }

    /**
     * @return iterable<string, array{string, callable(self): string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'macro workbook extension' => ['customers.xlsm', static fn (self $test): string => $test->workbookBytes(['S' => [['a']]]), 'macro_enabled'];
        yield 'macro content in an xlsx' => ['customers.xlsx', static fn (self $test): string => $test->macroWorkbook(), 'macro_enabled'];
        yield 'password protected' => ['customers.xlsx', static fn (): string => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 512).implode("\0", str_split('EncryptedPackage'))."\0".str_repeat("\0", 128), 'encrypted_file'];
        yield 'zip bomb' => ['customers.xlsx', static fn (self $test): string => $test->bomb(), 'archive_unsafe'];
        yield 'truncated xlsx' => ['customers.xlsx', static fn (self $test): string => substr($test->workbookBytes(['S' => [['a']]]), 0, 200), 'format_mismatch'];
        yield 'xlsx content named xls' => ['customers.xls', static fn (self $test): string => $test->workbookBytes(['S' => [['a']]]), 'format_mismatch'];
        yield 'csv content named xlsx' => ['customers.xlsx', static fn (): string => "name;email\nAnna;a@example.com\n", 'format_mismatch'];
        yield 'binary format' => ['customers.xlsb', static fn (self $test): string => $test->workbookBytes(['S' => [['a']]]), 'unsupported_format'];
        yield 'every sheet hidden' => ['customers.xlsx', static fn (self $test): string => $test->workbookBytes(['S' => [['a']]], 'xlsx', ['S']), 'sheet_unavailable'];
        yield 'hidden only xls' => ['customers.xls', static fn (self $test): string => $test->workbookBytes(['S' => [['a']]], 'xls', ['S']), 'sheet_unavailable'];
    }

    /**
     * @param  callable(self): string  $build
     */
    #[DataProvider('refusals')]
    public function test_unsafe_or_unsupported_workbooks_are_refused_without_a_run(string $name, callable $build, string $code): void
    {
        $this->actingAs($this->user)->post(route('import.runs.store'), [
            'target' => 'customers',
            'file' => $this->csvFile($build($this), $name),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file')
            ->assertJsonPath('errors.file.0', __('import::issues.'.$code));

        $this->assertSame(0, ImportRun::withoutTenantScope()->count());
    }

    public function test_a_truncated_package_that_still_looks_like_an_xlsx_is_unreadable(): void
    {
        $valid = $this->workbookBytes(['S' => $this->customerRows()]);
        $package = substr($valid, 0, (int) (strlen($valid) * 0.9));

        $this->actingAs($this->user)->post(route('import.runs.store'), [
            'target' => 'customers',
            'file' => $this->csvFile($package, 'customers.xlsx'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->assertSame(0, ImportRun::withoutTenantScope()->count());
    }

    public function test_the_row_column_and_cell_limits_apply_to_workbooks(): void
    {
        $bytes = $this->workbookBytes(['S' => $this->customerRows()]);

        foreach ([['import.max_columns', 3, 'too_many_columns'], ['import.max_rows', -17, 'too_many_rows'], ['import.max_cells', 5, 'too_many_cells']] as [$key, $value, $code]) {
            config([$key => $value]);

            $this->actingAs($this->user)->post(route('import.runs.store'), [
                'target' => 'customers',
                'file' => $this->csvFile($bytes, 'customers.xlsx'),
            ], ['Accept' => 'application/json'])
                ->assertUnprocessable()
                ->assertJsonPath('errors.file.0', __('import::issues.'.$code));

            config([$key => match ($key) {
                'import.max_columns' => 200,
                'import.max_rows' => 100000,
                default => 5000000,
            }]);
        }

        $this->assertSame(0, ImportRun::withoutTenantScope()->count());
    }

    public function test_a_workbook_run_belongs_to_its_tenant_only(): void
    {
        $run = $this->uploadWorkbook($this->workbookBytes(['S' => $this->customerRows()]), 'customers.xlsx');

        [$otherTenant, $other] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenant);

        $this->actingAs($other)->getJson(route('import.runs.show', ['run' => $run->id]))->assertNotFound();
    }

    public function macroWorkbook(): string
    {
        $valid = $this->writeTemporary($this->workbookBytes(['S' => [['a']]]));
        $zip = new ZipArchive;
        $zip->open($valid);
        $zip->addFromString('xl/vbaProject.bin', 'macro');
        $zip->close();

        return (string) file_get_contents($valid);
    }

    public function bomb(): string
    {
        return $this->zipBytes([...$this->minimalPackage(''), 'xl/worksheets/sheet2.xml' => str_repeat('0', 8 * 1048576)]);
    }
}

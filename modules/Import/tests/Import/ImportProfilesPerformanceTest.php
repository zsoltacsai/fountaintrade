<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\BuildsProfileFixtures;
use FountainTrade\Import\Tests\Concerns\BuildsWorkbooks;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('performance')]
final class ImportProfilesPerformanceTest extends TestCase
{
    use BuildsProfileFixtures;
    use BuildsWorkbooks;
    use InteractsWithImports;
    use RefreshDatabase;

    private const int ROWS = 5000;

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        if (getenv('IMPORT_PERF_REPORT') === false) {
            $this->markTestSkipped('Set IMPORT_PERF_REPORT=1 to run the 5000-row performance measurement.');
        }

        parent::setUp();

        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
        $this->prepareImports();
        $this->enableFeature('import.products');
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->setLimitOverrideForTenant($this->tenantId, 'products', self::ROWS + 10, actor: 'test');
        $this->actAsTenant($this->tenantId);
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkbooks();

        parent::tearDown();
    }

    private function importThroughProfile(string $label, string $bytes, string $name, ?string $profile): ImportRun
    {
        $upload = $this->actingAs($this->user)->post(route('import.runs.store'), [
            'target' => 'products',
            'file' => UploadedFile::fake()->createWithContent($name, $bytes),
        ], ['Accept' => 'application/json'])->assertCreated();
        $run = ImportRun::query()->withoutGlobalScopes()->findOrFail((int) $upload->json('run.id'));

        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id, 'profile' => $profile ?? '']))->assertOk();
        $this->actingAs($this->user)->putJson(route('import.runs.mapping.update', ['run' => $run->id]), [
            'mapping' => $profile === null ? ['sku' => 0, 'name' => 1, 'sale_price_gross' => 2, 'vat_rate' => 3] : $show->json('suggested_mapping'),
            'options' => $show->json('suggested_options') ?? [],
            'header_row' => $show->json('preview.header_row') ?? 1,
            'profile' => $profile,
        ])->assertOk();

        $started = microtime(true);
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $validated = microtime(true);
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();
        $applied = microtime(true);

        if (getenv('IMPORT_PERF_REPORT') !== false) {
            fwrite(STDERR, sprintf("\n[perf] %s: validate %.1fs, apply %.1fs, peak %.0f MB\n", $label, $validated - $started, $applied - $validated, memory_get_peak_usage(true) / 1048576));
        }

        $this->assertLessThan(600, $applied - $started);

        return $run->refresh();
    }

    private function assertAllImported(ImportRun $run): void
    {
        $this->assertSame(self::ROWS, $run->rows_created);
        $this->assertSame(0, $run->rows_failed);
        $this->assertSame(self::ROWS, DB::table('catalog_products')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_a_five_thousand_row_jutasoft_workbook_is_imported_in_chunks(): void
    {
        $rows = [];

        for ($index = 1; $index <= self::ROWS; $index++) {
            $rows[] = $this->jutasoftRow('', 'Item '.$index, 1270, $index % 7, 600, '27%', 'K-'.$index);
        }

        $bytes = $this->workbookBytes(['Raktárkészlet' => $this->jutasoftSheet($rows)]);

        $this->assertAllImported($this->importThroughProfile('jutasoft xlsx', $bytes, 'stock-list.xlsx', 'jutasoft_stock_list'));
    }

    public function test_a_five_thousand_row_axel_pro_xls_is_imported_in_chunks(): void
    {
        $rows = [];

        for ($index = 1; $index <= self::ROWS; $index++) {
            $rows[] = $this->axelRow('Item '.$index, 'AX-'.$index, (float) ($index % 9), 500, 1000, 1270, null);
        }

        $bytes = $this->workbookBytes($this->axelWorkbook($rows), 'xls');

        $this->assertAllImported($this->importThroughProfile('axel xls', $bytes, 'products.xls', 'axelpro_product_export'));
    }

    public function test_the_same_rows_as_a_plain_csv_without_a_profile_for_comparison(): void
    {
        $lines = ['sku;name;gross;vat'];

        for ($index = 1; $index <= self::ROWS; $index++) {
            $lines[] = 'K-'.$index.';Item '.$index.';1270;27%';
        }

        $this->assertAllImported($this->importThroughProfile('plain csv', implode("\n", $lines)."\n", 'products.csv', null));
    }
}

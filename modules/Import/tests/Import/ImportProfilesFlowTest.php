<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Profiles\ProfileRepository;
use FountainTrade\Import\Services\TargetRegistry;
use FountainTrade\Import\Tests\Concerns\BuildsProfileFixtures;
use FountainTrade\Import\Tests\Concerns\BuildsWorkbooks;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class ImportProfilesFlowTest extends TestCase
{
    use BuildsProfileFixtures;
    use BuildsWorkbooks;
    use InteractsWithImports;
    use RefreshDatabase;

    private int $tenantId;

    private User $user;

    private int $mainId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
        $this->prepareImports();
        $this->enableFeature('import.products');
        $this->enableFeature('import.stock');
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->mainId = $this->location('MAIN', 'Main shop');
        $this->location('WH', 'Warehouse');
        $this->actAsTenant($this->tenantId);
    }

    protected function tearDown(): void
    {
        $this->tearDownWorkbooks();

        parent::tearDown();
    }

    private function location(string $code, string $name): int
    {
        return (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $this->tenantId,
            'code' => $code,
            'name' => $name,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function postUpload(string $bytes, string $name, string $target, ?string $profile = null): TestResponse
    {
        return $this->actingAs($this->user)->post(route('import.runs.store'), [
            'target' => $target,
            'file' => UploadedFile::fake()->createWithContent($name, $bytes),
            ...($profile === null ? [] : ['profile' => $profile]),
        ], ['Accept' => 'application/json']);
    }

    private function upload(string $bytes, string $name, string $target, ?string $profile = null): ImportRun
    {
        $response = $this->postUpload($bytes, $name, $target, $profile);
        $response->assertCreated();

        return ImportRun::query()->withoutGlobalScopes()->findOrFail((int) $response->json('run.id'));
    }

    /**
     * @param  array<string, string>  $options
     * @return TestResponse<Response>
     */
    private function applyProfile(ImportRun $run, string $profile, array $options = []): TestResponse
    {
        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id, 'profile' => $profile]))->assertOk();

        return $this->actingAs($this->user)->putJson(route('import.runs.mapping.update', ['run' => $run->id]), [
            'mapping' => $show->json('suggested_mapping'),
            'options' => [...($show->json('suggested_options') ?? []), ...$options],
            'header_row' => $show->json('preview.header_row'),
            'profile' => $profile,
        ]);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function validated(string $bytes, string $name, string $target, string $profile, array $options = []): ImportRun
    {
        $run = $this->upload($bytes, $name, $target);

        $this->applyProfile($run, $profile, $options)->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();

        return $run->refresh();
    }

    private function start(ImportRun $run): void
    {
        $this->actingAs($this->user)->postJson(route('import.runs.dry-run', ['run' => $run->id]))->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();
    }

    /**
     * @return array<int, list<string>>
     */
    private function problems(ImportRun $run): array
    {
        $codes = [];

        foreach ($this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id, 'filter' => 'all']))->json('problems.data') as $problem) {
            $codes[$problem['row_number']] = array_column($problem['issues'], 'code');
        }

        return $codes;
    }

    /**
     * @return array<string, int>
     */
    private function skipped(ImportRun $run): array
    {
        $counts = [];

        foreach ($run->file_issues ?? [] as $issue) {
            if (isset($issue['count'])) {
                $counts[$issue['code']] = $issue['count'];
            }
        }

        return $counts;
    }

    private function product(string $sku): ?stdClass
    {
        return DB::table('catalog_products')->where('tenant_id', $this->tenantId)->where('sku', $sku)->first();
    }

    private function stock(string $sku): ?string
    {
        $productId = $this->product($sku)?->id;
        $value = DB::table('inventory_stock_levels')->where('product_id', $productId)->where('location_id', $this->mainId)->value('quantity');

        return $value === null ? null : (string) $value;
    }

    /**
     * @return list<list<mixed>>
     */
    private function jutasoftRows(): array
    {
        return [
            $this->jutasoftRow('5998000000012', 'Coffee', 1270, 5, 600, '27%', 'K-1'),
            $this->jutasoftRow('4006381333931', 'Tea', 105, 3, 50, '5%', 'K-2', 0, 'DB', '4006381333948;4006381333955'),
            $this->jutasoftRow('', 'No barcode', 500, 1, 200, '27%', 'K-3'),
            $this->jutasoftRow('12', 'Placeholder A', 0, 0, 0, '27%', '12'),
            $this->jutasoftRow('7', 'Placeholder B', 0, 0, 0, '', '7'),
            $this->jutasoftRow('5998000000029', 'Exempt AJT', 100, 1, 50, 'AJT', 'K-4'),
            $this->jutasoftRow('5998000000036', 'Exempt KAH', 100, 1, 50, 'KAH', 'K-5'),
            $this->jutasoftRow('1234567891131', 'Invented barcode', 300, 2, 100, '27%', 'K-6'),
            $this->jutasoftRow('5998000000043', 'Out of stock', 200, 0, 80, '27%', 'K-7'),
            $this->jutasoftRow('5998000000050', 'Negative stock', 200, -3, 80, '27%', 'K-8'),
            $this->jutasoftRow('45', 'Short barcode', 200, 4, 80, '27%', 'K-9', 0, 'DB'),
        ];
    }

    private function jutasoftWorkbook(): string
    {
        return $this->workbookBytes(['Raktárkészlet' => $this->jutasoftSheet($this->jutasoftRows())]);
    }

    public function test_the_profile_is_detected_from_the_header_row_and_suggests_mapping_options_and_header(): void
    {
        $run = $this->upload($this->jutasoftWorkbook(), 'stock-list.xlsx', 'products');

        $plain = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();
        $this->assertSame('jutasoft_stock_list', $plain->json('profiles.detected.key'));
        $this->assertSame(10, $plain->json('profiles.detected.header_row'));
        $this->assertNull($plain->json('profiles.selected'));
        $this->assertContains('jutasoft_stock_list', array_column($plain->json('profiles.available'), 'key'));

        $chosen = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id, 'profile' => 'jutasoft_stock_list']))->assertOk();
        $this->assertSame('jutasoft_stock_list', $chosen->json('profiles.selected'));
        $this->assertFalse($chosen->json('profiles.mismatch'));
        $this->assertSame(10, $chosen->json('preview.header_row'));
        $this->assertSame('Vonalkód', $chosen->json('preview.headers.0'));
        $this->assertSame(10, $chosen->json('suggested_mapping.sku'));
        $this->assertSame(3, $chosen->json('suggested_mapping.sale_price_gross'));
        $this->assertSame('on', $chosen->json('suggested_options.skip_placeholder_rows'));
        $this->assertContains('skip_placeholder_rows', array_column($chosen->json('target_options'), 'key'));

        $none = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id, 'profile' => '']))->assertOk();
        $this->assertNull($none->json('profiles.selected'));
        $this->assertArrayNotHasKey('suggested_options', $none->json());
    }

    public function test_the_upload_can_preselect_a_profile_and_rejects_one_that_does_not_fit(): void
    {
        $run = $this->upload($this->jutasoftWorkbook(), 'stock-list.xlsx', 'products', 'jutasoft_stock_list');
        $this->assertSame('jutasoft_stock_list', $run->profile);
        $this->assertSame(1, $run->profile_version);
        $this->assertSame(10, $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->json('preview.header_row'));

        $this->postUpload($this->jutasoftWorkbook(), 'stock-list.xlsx', 'products', 'does_not_exist')->assertUnprocessable()->assertJsonValidationErrors(['profile']);
        $this->postUpload("a;b\n1;2\n", 'plain.csv', 'products', 'jutasoft_stock_list')->assertUnprocessable();
    }

    public function test_a_profile_that_does_not_match_the_file_cannot_be_saved(): void
    {
        $run = $this->upload($this->jutasoftWorkbook(), 'stock-list.xlsx', 'products');

        $this->actingAs($this->user)->putJson(route('import.runs.mapping.update', ['run' => $run->id]), [
            'mapping' => ['sku' => 10, 'name' => 1],
            'header_row' => 1,
            'profile' => 'jutasoft_stock_list',
        ])->assertUnprocessable();

        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id, 'profile' => 'jutasoft_stock_list', 'header_row' => 1]))->assertOk();
        $this->assertTrue($show->json('profiles.mismatch'));
    }

    public function test_the_jutasoft_export_is_imported_as_products_with_summary_and_placeholder_rows_left_out(): void
    {
        $run = $this->validated($this->jutasoftWorkbook(), 'stock-list.xlsx', 'products', 'jutasoft_stock_list');

        $this->assertSame('validated', $run->status->value);
        $this->assertSame(10, $run->header_row);
        $this->assertSame(7, $run->rows_created);
        $this->assertSame(2, $run->rows_failed);
        $this->assertEquals(['profile_skipped_summary' => 5, 'profile_skipped_placeholder' => 2], $this->skipped($run));
        $this->assertSame(7, $run->rows_profile_skipped);
        $this->assertSame($run->rows_total, $run->rows_created + $run->rows_updated + $run->rows_unchanged + $run->rows_skipped + $run->rows_failed + $run->rows_profile_skipped);
        $this->assertSame(7, $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->json('run.rows.profile_skipped'));

        $problems = $this->problems($run);
        $this->assertContains('unknown_vat_rate', $problems[17] ?? []);
        $this->assertContains('unknown_vat_rate', $problems[18] ?? []);
        $this->assertContains('barcode_checksum', $problems[19] ?? []);
        $this->assertContains('profile_barcode_ignored', $problems[22] ?? []);
        $this->assertArrayNotHasKey(23, $problems);

        $this->start($run);
        $run->refresh();

        $this->assertSame('completed_with_errors', $run->status->value);
        $this->assertSame(7, DB::table('catalog_products')->where('tenant_id', $this->tenantId)->count());
        $this->assertNull($this->product('12'));
        $this->assertNull($this->product('K-4'));

        $coffee = $this->product('K-1');
        $this->assertNotNull($coffee);
        $this->assertSame([1000, 1270, 600, 'pcs'], [(int) $coffee->sale_price_net, (int) $coffee->sale_price_gross, (int) $coffee->purchase_price_net, $coffee->unit]);
        $this->assertSame(100, (int) $this->product('K-2')?->sale_price_net);
        $this->assertSame(3, DB::table('catalog_product_barcodes')->where('product_id', $this->product('K-2')?->id)->count());
        $this->assertSame(0, DB::table('catalog_product_barcodes')->where('product_id', $this->product('K-9')?->id)->count());
        $this->assertSame(0, DB::table('catalog_product_barcodes')->where('product_id', $this->product('K-3')?->id)->count());
    }

    public function test_the_placeholder_rows_can_be_imported_when_the_option_is_off(): void
    {
        $run = $this->validated($this->jutasoftWorkbook(), 'stock-list.xlsx', 'products', 'jutasoft_stock_list', ['skip_placeholder_rows' => 'off']);

        $this->assertSame(9, $run->rows_created);
        $this->assertEquals(['profile_skipped_summary' => 5], $this->skipped($run));
        $this->assertSame('off', $run->options['skip_placeholder_rows']);
    }

    public function test_the_user_can_still_edit_the_mapping_of_a_profile(): void
    {
        $run = $this->upload($this->jutasoftWorkbook(), 'stock-list.xlsx', 'products');
        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id, 'profile' => 'jutasoft_stock_list']))->assertOk();
        $mapping = $show->json('suggested_mapping');
        unset($mapping['purchase_price_net'], $mapping['unit']);
        $mapping['description'] = 2;

        $this->actingAs($this->user)->putJson(route('import.runs.mapping.update', ['run' => $run->id]), [
            'mapping' => $mapping,
            'options' => $show->json('suggested_options'),
            'header_row' => 10,
            'profile' => 'jutasoft_stock_list',
        ])->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->start($run->refresh());

        $coffee = $this->product('K-1');
        $this->assertNull($coffee?->purchase_price_net);
        $this->assertNull($coffee?->unit);
        $this->assertSame('Gyártó', $coffee?->description);
        $this->assertEquals(['profile_skipped_summary' => 5, 'profile_skipped_placeholder' => 2], $this->skipped($run->refresh()));
    }

    public function test_the_jutasoft_stock_is_imported_into_the_chosen_location(): void
    {
        foreach (['K-1', 'K-2', 'K-3', 'K-4', 'K-7', 'K-8'] as $sku) {
            DB::table('catalog_products')->insert(['tenant_id' => $this->tenantId, 'sku' => $sku, 'name' => $sku, 'type' => 'finished_good', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        $without = $this->validated($this->jutasoftWorkbook(), 'stock-list.xlsx', 'stock', 'jutasoft_stock_list');
        $this->assertContains('location_required', $this->problems($without)[12] ?? []);
        $this->assertSame(0, $without->rows_created);

        $options = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $without->id, 'profile' => 'jutasoft_stock_list']))->json('target_options');
        $location = array_values(array_filter($options, static fn (array $option): bool => $option['key'] === 'default_location'))[0];
        $this->assertSame(['', (string) $this->mainId], array_slice(array_column($location['values'], 'value'), 0, 2));
        $this->assertSame('Main shop', $location['values'][1]['label']);

        $run = $this->validated($this->jutasoftWorkbook(), 'stock-list.xlsx', 'stock', 'jutasoft_stock_list', ['default_location' => (string) $this->mainId]);

        $this->assertEquals(['profile_skipped_summary' => 5, 'profile_skipped_placeholder' => 2, 'profile_skipped_zero_quantity' => 1], $this->skipped($run));
        $problems = $this->problems($run);
        $this->assertContains('unknown_product', $problems[19] ?? []);
        $this->assertContains('quantity_negative', $problems[21] ?? []);
        $this->assertContains('unknown_product', $problems[22] ?? []);

        $this->start($run);

        $this->assertSame('5', rtrim(rtrim((string) $this->stock('K-1'), '0'), '.'));
        $this->assertSame(1, (int) $this->stock('K-3'));
        $this->assertSame(1, (int) $this->stock('K-4'));
        $this->assertNull($this->stock('K-7'));
        $this->assertNull($this->stock('K-8'));
        $this->assertSame(4, DB::table('inventory_stock_movements')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_the_consignment_quantity_is_never_imported(): void
    {
        DB::table('catalog_products')->insert(['tenant_id' => $this->tenantId, 'sku' => 'K-1', 'name' => 'K-1', 'type' => 'finished_good', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $rows = [$this->jutasoftRow('5998000000012', 'Coffee', 1270, 0, 600, '27%', 'K-1', 9)];

        $run = $this->validated($this->workbookBytes(['Raktárkészlet' => $this->jutasoftSheet($rows)]), 'stock-list.xlsx', 'stock', 'jutasoft_stock_list', ['default_location' => (string) $this->mainId]);
        $this->start($run);

        $this->assertNull($this->stock('K-1'));
        $this->assertSame(0, DB::table('inventory_stock_movements')->count());
    }

    /**
     * @return list<list<mixed>>
     */
    private function axelProfileRows(): array
    {
        return [
            $this->axelRow('Alpha', 'AX-1', 5.0, 500, 1000, 1270, 5997412751154.0),
            $this->axelRow('Beta', null, 2.0, 100, 1000, 1180, 4006381333931.0, 'm'),
            $this->axelRow('Gamma', 1001.0, 0.0, 10, 100, 105, 59974127511.0, 'cs'),
            $this->axelRow('Delta', 'AX-4', 1.0, 10, 1000, 1500, 5997412751161.0),
            $this->axelRow('Zero price', 'AX-5', 1.0, 0, 0, 0, 5997412751178.0),
            $this->axelRow('Euro', 'AX-6', 1.0, 10, 1000, 1270, 5997412751185.0, 'db', 'EUR'),
            $this->axelRow('Short barcode only', null, 1.0, 1, 100, 127, 123.0),
            $this->axelRow('Duplicate barcode', 'AX-8', 1.0, 10, 1000, 1270, 5997412751154.0),
            $this->axelRow('Nothing to identify', null, 1.0, 10, 1000, 1270, null),
            $this->axelRow('Negative stock', 'AX-10', -2.0, 10, 1000, 1270, 5997412751192.0),
            $this->axelRow('Alpha', 'AX-11', 7.0, 10, 1000, 1270, 5997412751208.0),
        ];
    }

    private function axelBytes(): string
    {
        return $this->workbookBytes($this->axelWorkbook($this->axelProfileRows()), 'xls');
    }

    public function test_the_axel_pro_export_is_imported_with_a_derived_vat_rate_and_barcode_keys(): void
    {
        $run = $this->validated($this->axelBytes(), 'products.xls', 'products', 'axelpro_product_export');

        $this->assertSame('Munka2', $run->sheet);
        $this->assertSame(1, $run->header_row);
        $this->assertSame('on', $run->options['sku_from_barcode']);
        $this->assertSame(6, $run->rows_created);
        $this->assertSame(5, $run->rows_failed);

        $problems = $this->problems($run);
        $this->assertSame(['possible_lost_leading_zeros'], $problems[4] ?? []);
        $this->assertArrayNotHasKey(2, $problems);
        $this->assertArrayNotHasKey(3, $problems);
        $this->assertContains('vat_ratio_mismatch', $problems[5] ?? []);
        $this->assertContains('vat_rate_underivable', $problems[6] ?? []);
        $this->assertSame(['unsupported_currency', 'unsupported_currency'], $problems[7] ?? []);
        $this->assertContains('profile_barcode_ignored', $problems[8] ?? []);
        $this->assertContains('required_missing', $problems[8] ?? []);
        $this->assertContains('duplicate_barcode_in_file', $problems[9] ?? []);
        $this->assertContains('required_missing', $problems[10] ?? []);

        $this->start($run);
        $run->refresh();

        $alpha = $this->product('AX-1');
        $this->assertNotNull($alpha);
        $this->assertSame([500, 1000, 1270, 'pcs', 'standard'], [(int) $alpha->purchase_price_net, (int) $alpha->sale_price_net, (int) $alpha->sale_price_gross, $alpha->unit, $alpha->vat_rate_code]);
        $beta = $this->product('4006381333931');
        $gamma = $this->product('1001');
        $this->assertNotNull($beta);
        $this->assertNotNull($gamma);
        $this->assertSame('m', $beta->unit);
        $this->assertSame('cs', $gamma->unit);
        $this->assertSame(100, (int) $gamma->sale_price_net);
        $this->assertSame(105, (int) $gamma->sale_price_gross);
        $this->assertNull($this->product('AX-5')?->vat_rate_code);
        $this->assertSame(0, (int) $this->product('AX-5')?->sale_price_gross);
        $this->assertNull($this->product('AX-4'));
        $this->assertNull($this->product('AX-6'));
        $this->assertNull($this->product('AX-8'));
        $this->assertSame(2, DB::table('catalog_products')->where('tenant_id', $this->tenantId)->where('name', 'Alpha')->count());
        $this->assertSame('5997412751154', DB::table('catalog_product_barcodes')->where('product_id', $alpha->id)->value('barcode'));
    }

    public function test_the_axel_pro_stock_resolves_products_by_sku_or_barcode(): void
    {
        $products = $this->validated($this->axelBytes(), 'products.xls', 'products', 'axelpro_product_export');
        $this->start($products);

        $run = $this->validated($this->axelBytes(), 'products.xls', 'stock', 'axelpro_product_export', ['default_location' => (string) $this->mainId]);

        $this->assertEquals(['profile_skipped_zero_quantity' => 1], $this->skipped($run));
        $this->assertSame(4, $run->rows_created);
        $this->assertSame(6, $run->rows_failed);

        $problems = $this->problems($run);
        $this->assertContains('quantity_negative', $problems[11] ?? []);
        $this->assertContains('required_missing', $problems[10] ?? []);
        $this->assertContains('unknown_product', $problems[5] ?? []);

        $this->start($run);

        $this->assertSame(5, (int) $this->stock('AX-1'));
        $this->assertSame(2, (int) $this->stock('4006381333931'));
        $this->assertSame(1, (int) $this->stock('AX-5'));
        $this->assertSame(7, (int) $this->stock('AX-11'));
        $this->assertNull($this->stock('1001'));
        $this->assertNull($this->stock('AX-10'));
    }

    public function test_a_run_whose_profile_changed_after_saving_must_be_saved_again(): void
    {
        $run = $this->validated($this->axelBytes(), 'products.xls', 'products', 'axelpro_product_export');
        DB::table('import_runs')->where('id', $run->id)->update(['profile_version' => 99]);

        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('validation_failed', $run->status->value);
        $this->assertSame('profile_outdated', $run->failure_code);
    }

    public function test_the_profile_is_part_of_the_mapping_hash_and_the_start_audit(): void
    {
        $run = $this->upload($this->axelBytes(), 'products.xls', 'products');
        $this->applyProfile($run, 'axelpro_product_export')->assertOk();
        $withProfile = $run->refresh()->mapping_hash;

        $this->actingAs($this->user)->putJson(route('import.runs.mapping.update', ['run' => $run->id]), [
            'mapping' => $run->mapping,
            'options' => $run->options,
            'header_row' => 1,
        ])->assertOk();

        $this->assertNull($run->refresh()->profile);
        $this->assertNotSame($withProfile, $run->mapping_hash);

        $this->applyProfile($run, 'axelpro_product_export')->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();

        $started = DB::table('core_audit_logs')->where('action', 'import.run.started')->where('subject_id', $run->id)->first();
        $this->assertNotNull($started);
        $this->assertStringContainsString('axelpro_product_export', (string) json_encode($started));
    }

    public function test_another_tenant_cannot_use_the_profile_of_a_run_it_does_not_own(): void
    {
        $run = $this->upload($this->axelBytes(), 'products.xls', 'products', 'axelpro_product_export');
        [$otherTenant, $other] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($otherTenant);

        $this->actingAs($other)->getJson(route('import.runs.show', ['run' => $run->id, 'profile' => 'axelpro_product_export']))->assertNotFound();
        $this->actingAs($other)->putJson(route('import.runs.mapping.update', ['run' => $run->id]), ['mapping' => [], 'profile' => 'axelpro_product_export'])->assertNotFound();
    }

    public function test_a_price_pair_that_fits_more_than_one_vat_rate_is_a_row_error_and_never_imported_without_vat(): void
    {
        $rows = [$this->axelRow('Tiny', 'AX-T', 1.0, 1, 1, 1, null), $this->axelRow('Normal', 'AX-N', 1.0, 500, 1000, 1270, null)];
        $run = $this->validated($this->workbookBytes($this->axelWorkbook($rows), 'xls'), 'products.xls', 'products', 'axelpro_product_export');

        $this->assertSame(1, $run->rows_created);
        $this->assertSame(1, $run->rows_failed);
        $this->assertContains('vat_rate_ambiguous', $this->problems($run)[2] ?? []);

        $this->start($run);

        $this->assertNull($this->product('AX-T'));
        $this->assertNotNull($this->product('AX-N'));
    }

    public function test_every_bundled_profile_only_uses_fields_and_options_its_targets_declare(): void
    {
        $registry = $this->app->make(TargetRegistry::class);
        $profiles = $this->app->make(ProfileRepository::class)->all();

        $this->assertNotSame([], $profiles);

        foreach ($profiles as $profile) {
            foreach (array_keys($profile->targets) as $targetKey) {
                $target = $registry->find($targetKey);
                $this->assertNotNull($target, $profile->key.' → '.$targetKey);
                $this->assertTrue($profile->declaredBy($target), $profile->key.' → '.$targetKey);
            }
        }
    }
}

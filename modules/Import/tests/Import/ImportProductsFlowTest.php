<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class ImportProductsFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private const array MAPPING = ['sku' => 0, 'name' => 1, 'type' => 2, 'category' => 3, 'description' => 4, 'active' => 5];

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        $this->enableFeature('import.products');
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function validated(string $csv, array $options = []): ImportRun
    {
        $run = $this->uploadedRun($this->user, $csv, 'products.csv', 'products');

        $this->saveMapping($this->user, $run, self::MAPPING, $options)->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();

        return $run->refresh();
    }

    private function start(ImportRun $run): void
    {
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();
    }

    private function csv(string ...$rows): string
    {
        return implode("\n", ['sku;name;type;category;description;active', ...$rows])."\n";
    }

    private function productCount(?int $tenantId = null): int
    {
        return DB::table('catalog_products')->where('tenant_id', $tenantId ?? $this->tenantId)->count();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(array $attributes, ?int $tenantId = null): int
    {
        return (int) DB::table('catalog_products')->insertGetId(array_merge([
            'tenant_id' => $tenantId ?? $this->tenantId,
            'sku' => 'EXISTING-'.bin2hex(random_bytes(3)),
            'name' => 'Existing',
            'type' => 'finished_good',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function category(string $name, ?int $tenantId = null): int
    {
        return (int) DB::table('catalog_categories')->insertGetId([
            'tenant_id' => $tenantId ?? $this->tenantId,
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function value(int $id, string $column): mixed
    {
        return DB::table('catalog_products')->where('id', $id)->value($column);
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

    /**
     * @return array<int, list<string>>
     */
    private function problemCodes(ImportRun $run): array
    {
        $codes = [];

        foreach ($this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->json('problems.data') as $problem) {
            $codes[$problem['row_number']] = array_column($problem['issues'], 'code');
        }

        return $codes;
    }

    public function test_the_products_target_is_offered_with_its_fields_and_a_sample_header(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('import.index'))->assertOk();

        $targets = array_column($response->json('targets'), null, 'key');
        $this->assertArrayHasKey('products', $targets);
        $this->assertSame(['sku', 'name', 'type', 'category', 'brand', 'description', 'active', 'barcode', 'secondary_barcodes', 'unit', 'sale_price_net', 'sale_price_gross', 'purchase_price_net', 'vat_rate'], array_column($targets['products']['fields'], 'key'));

        $sample = $this->actingAs($this->user)->get(route('import.sample', ['target' => 'products']));
        $sample->assertOk();
        $header = implode(';', array_map(static fn (string $field): string => (string) __('catalog::import.fields.'.$field), ['sku', 'name', 'type', 'category', 'brand', 'description', 'active']));
        $this->assertStringContainsString($header, $sample->streamedContent());
    }

    public function test_validation_and_dry_run_leave_products_events_and_audit_untouched(): void
    {
        $created = 0;
        Event::listen(ProductCreated::class, static function () use (&$created): void {
            $created++;
        });

        $run = $this->validated($this->csv('A-1;Alpha;;;;', 'B-2;Beta;;;;'));

        $this->assertSame('validated', $run->status->value);
        $this->assertSame(2, $run->rows_created);

        $this->actingAs($this->user)->postJson(route('import.runs.dry-run', ['run' => $run->id]))->assertOk();

        $run->refresh();
        $this->assertSame('dry_run_done', $run->status->value);
        $this->assertSame(2, $run->rows_created);
        $this->assertSame(0, $this->productCount());
        $this->assertSame(0, $created);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'catalog.%')->count());
    }

    public function test_apply_writes_through_the_catalog_with_defaults_events_and_audit(): void
    {
        $category = $this->category('Coffee');
        $runIds = [];
        Event::listen(ProductCreated::class, static function (ProductCreated $event) use (&$runIds): void {
            $runIds[] = $event->importRunId;
        });

        $run = $this->validated($this->csv('A-1;Alpha;;Coffee;Strong;', 'B-2;Beta;;;;'));
        $this->start($run);

        $run->refresh();
        $this->assertSame('completed', $run->status->value);
        $this->assertSame(2, $run->rows_created);

        $alpha = DB::table('catalog_products')->where('sku', 'A-1')->first();
        $this->assertNotNull($alpha);
        $this->assertSame('finished_good', $alpha->type);
        $this->assertSame($category, (int) $alpha->category_id);
        $this->assertSame('Strong', $alpha->description);
        $this->assertSame(1, (int) $alpha->active);
        $this->assertSame([$run->id, $run->id], $runIds);

        $audit = $this->auditRows('catalog.product.created');
        $this->assertCount(2, $audit);
        $this->assertSame($this->user->id, $audit[0]['actor_id']);
        $this->assertSame($run->id, $audit[0]['context']['import_run_id'] ?? null);
    }

    public function test_re_importing_the_same_file_changes_nothing(): void
    {
        $csv = $this->csv('A-1;Alpha;raw_material;;Strong;1', 'B-2;Beta;;;;');
        $this->start($this->validated($csv));

        $second = $this->validated($csv);
        $this->start($second);

        $second->refresh();
        $this->assertSame('completed', $second->status->value);
        $this->assertSame(2, $second->rows_unchanged);
        $this->assertSame(0, $second->rows_created + $second->rows_updated);
        $this->assertCount(2, $this->auditRows('catalog.product.created'));
        $this->assertSame([], $this->auditRows('catalog.product.updated'));
    }

    public function test_an_existing_product_is_matched_by_its_sku_ignoring_case_and_accents(): void
    {
        $id = $this->product(['sku' => 'Kávé-01', 'name' => 'Old name', 'type' => 'raw_material', 'description' => 'Keep me']);

        $run = $this->validated($this->csv('kave-01;New name;;;;'));
        $this->start($run);

        $run->refresh();
        $this->assertSame(1, $run->rows_updated);
        $this->assertSame(1, $this->productCount());
        $this->assertSame('New name', $this->value($id, 'name'));
        $this->assertSame('Kávé-01', $this->value($id, 'sku'));
        $this->assertSame('raw_material', $this->value($id, 'type'));
        $this->assertSame('Keep me', $this->value($id, 'description'));
        $this->assertCount(1, $this->auditRows('catalog.product.updated'));
    }

    public function test_the_skip_option_leaves_existing_products_alone(): void
    {
        $id = $this->product(['sku' => 'A-1', 'name' => 'Old name']);

        $run = $this->validated($this->csv('A-1;New name;;;;'), ['on_existing' => 'skip']);
        $this->start($run);

        $this->assertSame(1, $run->refresh()->rows_skipped);
        $this->assertSame('Old name', $this->value($id, 'name'));
    }

    public function test_the_default_type_applies_to_new_products_only_and_labels_map_to_types(): void
    {
        $existing = $this->product(['sku' => 'OLD-1', 'name' => 'Old', 'type' => 'raw_material']);

        $run = $this->validated($this->csv('OLD-1;Old renamed;;;;', 'NEW-1;New;;;;', 'NEW-2;New two;Raw material;;;'), ['default_type' => 'semi_finished']);
        $this->start($run);

        $this->assertSame('raw_material', $this->value($existing, 'type'));
        $this->assertSame('semi_finished', DB::table('catalog_products')->where('sku', 'NEW-1')->value('type'));
        $this->assertSame('raw_material', DB::table('catalog_products')->where('sku', 'NEW-2')->value('type'));
    }

    public function test_invalid_rows_are_reported_with_codes_and_never_written(): void
    {
        $this->category('Coffee');

        $run = $this->validated($this->csv(
            'OK-1;Fine;;Coffee;;',
            'OK-2;;;;;',
            'OK-3;Bad category;;Missing;;',
            'ok-1;Duplicate;;;;',
            'OK-4;Bad type;spaceship;;;',
            ';No sku;;;;',
        ));

        $this->assertSame(5, $run->rows_failed);

        $codes = $this->problemCodes($run);
        $this->assertContains('required_missing', $codes[3] ?? []);
        $this->assertContains('unknown_category', $codes[4] ?? []);
        $this->assertContains('duplicate_key_in_file', $codes[5] ?? []);
        $this->assertContains('invalid_value', $codes[6] ?? []);
        $this->assertContains('required_missing', $codes[7] ?? []);

        $this->start($run);
        $this->assertSame(1, $this->productCount());
    }

    public function test_a_blank_category_cell_clears_the_category_only_when_empty_values_clear(): void
    {
        $category = $this->category('Coffee');
        $id = $this->product(['sku' => 'A-1', 'category_id' => $category]);

        $this->start($this->validated($this->csv('A-1;Renamed;;;;')));
        $this->assertSame($category, (int) $this->value($id, 'category_id'));

        $this->start($this->validated($this->csv('A-1;Renamed;;;;'), ['empty_value' => 'clear']));
        $this->assertNull($this->value($id, 'category_id'));
    }

    public function test_the_products_limit_is_reported_in_the_preview_and_enforced_on_apply(): void
    {
        $this->app->make(Entitlements::class)->setLimitOverrideForTenant($this->tenantId, 'products', 3, actor: 'test');
        $this->product(['sku' => 'OLD-1', 'name' => 'Old']);

        $run = $this->validated($this->csv('OLD-1;Old renamed;;;;', 'N-1;One;;;;', 'N-2;Two;;;;', 'N-3;Three;;;;'));

        $this->assertSame(2, $run->rows_created);
        $this->assertSame(1, $run->rows_updated);
        $this->assertSame(1, $run->rows_failed);
        $this->assertContains('limit_exceeded', $this->problemCodes($run)[5] ?? []);

        $this->start($run);

        $run->refresh();
        $this->assertSame(2, $run->rows_created);
        $this->assertSame(1, $run->rows_updated);
        $this->assertSame(3, $this->productCount());
        $this->assertSame(0, DB::table('catalog_products')->where('sku', 'N-3')->count());
    }

    public function test_updates_still_work_when_the_tenant_is_already_over_the_limit(): void
    {
        $this->product(['sku' => 'A-1', 'name' => 'One']);
        $this->product(['sku' => 'A-2', 'name' => 'Two']);
        $this->app->make(Entitlements::class)->setLimitOverrideForTenant($this->tenantId, 'products', 1, actor: 'test');

        $run = $this->validated($this->csv('A-1;One renamed;;;;', 'A-3;Three;;;;'));
        $this->start($run);

        $run->refresh();
        $this->assertSame(1, $run->rows_updated);
        $this->assertSame(1, $run->rows_failed);
        $this->assertSame(2, $this->productCount());
    }

    public function test_another_tenants_products_are_never_matched_or_changed(): void
    {
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $foreign = $this->product(['sku' => 'A-1', 'name' => 'Foreign'], $otherTenant);

        $run = $this->validated($this->csv('A-1;Mine;;;;'));
        $this->start($run);

        $this->assertSame(1, $run->refresh()->rows_created);
        $this->assertSame('Foreign', $this->value($foreign, 'name'));
        $this->assertSame(1, $this->productCount());
        $this->assertSame(1, $this->productCount($otherTenant));
    }

    public function test_a_category_of_another_tenant_is_not_found(): void
    {
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $this->category('Foreign category', $otherTenant);

        $run = $this->validated($this->csv('A-1;Alpha;;Foreign category;;'));

        $this->assertSame(1, $run->rows_failed);
        $this->assertContains('unknown_category', $this->problemCodes($run)[2] ?? []);
    }

    public function test_the_products_target_needs_its_own_flag_and_the_catalog_permission(): void
    {
        $this->disableFeature('import.products');

        $this->assertNotContains('products', array_column($this->actingAs($this->user)->getJson(route('import.index'))->json('targets'), 'key'));
        $this->uploadCsv($this->user, $this->csv('A-1;Alpha;;;;'), 'products.csv', 'products')->assertNotFound();

        $this->enableFeature('import.products');
        $importOnly = $this->memberOf($this->tenantId, $this->customRoleId($this->tenantId, 'Importer', ['import.view', 'import.run']));

        $this->assertNotContains('products', array_column($this->actingAs($importOnly)->getJson(route('import.index'))->json('targets'), 'key'));
        $this->uploadCsv($importOnly, $this->csv('A-1;Alpha;;;;'), 'products.csv', 'products')->assertForbidden();
    }

    public function test_the_import_pages_stay_reachable_when_only_the_products_flag_is_on(): void
    {
        $this->disableFeature('import.customers');

        $response = $this->actingAs($this->user)->getJson(route('import.index'))->assertOk();

        $this->assertSame(['products'], array_column($response->json('targets'), 'key'));
    }

    public function test_the_import_pages_are_hidden_when_no_target_flag_is_on(): void
    {
        $this->disableFeature('import.customers');
        $this->disableFeature('import.products');

        $this->actingAs($this->user)->getJson(route('import.index'))->assertNotFound();
    }

    public function test_no_cell_values_reach_the_ledger_or_the_import_audit(): void
    {
        $run = $this->validated($this->csv('SECRET-SKU-1;Titkos Termék;;;Rejtett leírás;', 'BAD-1;;;Nincs ilyen;;'));
        $this->start($run);

        $haystack = json_encode([
            DB::table('import_run_rows')->where('run_id', $run->id)->get()->all(),
            DB::table('core_audit_logs')->where('action', 'like', 'import.%')->get()->all(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        foreach (['SECRET-SKU-1', 'Titkos Termék', 'Rejtett leírás', 'Nincs ilyen', 'BAD-1'] as $value) {
            $this->assertStringNotContainsString($value, $haystack);
        }
    }
}

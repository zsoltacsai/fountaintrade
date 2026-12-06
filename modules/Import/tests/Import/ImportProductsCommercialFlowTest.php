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

final class ImportProductsCommercialFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private const array MAPPING = ['sku' => 0, 'name' => 1, 'barcode' => 2, 'unit' => 3, 'sale_price_gross' => 4, 'purchase_price_net' => 5, 'vat_rate' => 6];

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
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

    private function csv(string ...$rows): string
    {
        return implode("\n", ['sku;name;barcode;unit;gross;purchase;vat', ...$rows])."\n";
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

    public function test_a_retail_export_with_gross_prices_and_vat_texts_is_imported_with_derived_net_prices(): void
    {
        $run = $this->validated($this->csv(
            'A-1;Alpha;5998000000012;db;1270;600;27%',
            'A-2;Beta;4006381333931;kg;105;50;5%',
            'A-3;Gamma;;;0;0;0%',
            'A-4;Exempt;;;1000;;AAM',
        ));

        $this->assertSame(4, $run->rows_created);
        $this->assertSame(0, $run->rows_failed);

        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();

        $alpha = DB::table('catalog_products')->where('sku', 'A-1')->first();
        $this->assertNotNull($alpha);
        $this->assertSame([1000, 1270, 600, 'standard', 'pcs', 'HUF'], [(int) $alpha->sale_price_net, (int) $alpha->sale_price_gross, (int) $alpha->purchase_price_net, $alpha->vat_rate_code, $alpha->unit, $alpha->price_currency]);
        $this->assertSame(100, (int) DB::table('catalog_products')->where('sku', 'A-2')->value('sale_price_net'));
        $this->assertSame('aam', DB::table('catalog_products')->where('sku', 'A-4')->value('vat_rate_code'));
        $this->assertSame(1000, (int) DB::table('catalog_products')->where('sku', 'A-4')->value('sale_price_net'));
        $this->assertSame(2, DB::table('catalog_product_barcodes')->count());
    }

    public function test_row_errors_cover_unknown_vat_negative_prices_and_duplicate_barcodes(): void
    {
        $run = $this->validated($this->csv(
            'B-1;Fine;5998000000012;;1270;;27%',
            'B-2;Unknown vat;;;100;;AJT',
            'B-3;Negative;;;-5;;27%',
            'B-4;Duplicate in file;5998000000012;;;;',
            'B-5;Not a barcode;5.998E+12;;;;',
        ));

        $codes = $this->problemCodes($run);
        $this->assertContains('unknown_vat_rate', $codes[3] ?? []);
        $this->assertContains('negative_price', $codes[4] ?? []);
        $this->assertContains('duplicate_barcode_in_file', $codes[5] ?? []);
        $this->assertContains('invalid_barcode', $codes[6] ?? []);
        $this->assertSame(4, $run->rows_failed);

        $this->actingAs($this->user)->postJson(route('import.runs.dry-run', ['run' => $run->id]))->assertOk();
        $this->assertSame(0, DB::table('catalog_products')->count());

        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();
        $this->assertSame(1, DB::table('catalog_products')->count());
    }

    public function test_a_barcode_of_an_existing_product_fails_the_row_and_another_tenant_does_not_matter(): void
    {
        [$otherTenant] = $this->tenantWithMember(SystemRole::Manager);
        $foreign = (int) DB::table('catalog_products')->insertGetId(['tenant_id' => $otherTenant, 'sku' => 'F-1', 'name' => 'Foreign', 'type' => 'finished_good', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('catalog_product_barcodes')->insert(['tenant_id' => $otherTenant, 'product_id' => $foreign, 'barcode' => '5998000000012', 'barcode_key' => '5998000000012', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->user)->postJson(route('catalog.products.store'), ['sku' => 'OWN-1', 'name' => 'Own', 'type' => 'finished_good', 'barcode' => '4006381333931'])->assertCreated();

        $run = $this->validated($this->csv('N-1;Takes foreign code;5998000000012;;;;', 'N-2;Takes own code;4006381333931;;;;'));

        $this->assertSame(1, $run->rows_created);
        $this->assertContains('duplicate_barcode', $this->problemCodes($run)[3] ?? []);
    }
}

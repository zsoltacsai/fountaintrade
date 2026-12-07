<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Import;

use App\Models\User;
use FountainTrade\Catalog\Import\ProductImportTarget;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProductImportCommercialFieldsTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $manager;

    private ProductImportTarget $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');

        [$this->tenantId, $this->manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($this->tenantId, 'start', actor: 'test');
        $this->actAsTenant($this->tenantId);
        $this->target = $this->app->make(ProductImportTarget::class);
    }

    /**
     * @param  array<string, scalar|null>  $values
     */
    private function record(array $values, int $row = 2): ImportRecord
    {
        return new ImportRecord($row, ['sku' => 'P-1', 'name' => 'Alpha', ...$values]);
    }

    private function context(ImportMode $mode = ImportMode::Apply, int $runId = 7): ImportContext
    {
        return new ImportContext(runId: $runId, actorId: null, mode: $mode);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function optioned(array $options): ImportContext
    {
        return new ImportContext(runId: 7, actorId: null, mode: ImportMode::Apply, options: $options);
    }

    /**
     * @param  list<ImportIssue>  $issues
     * @return list<string>
     */
    private function codes(array $issues): array
    {
        return array_map(static fn (ImportIssue $issue): string => $issue->code.'@'.$issue->field, $issues);
    }

    public function test_the_field_list_carries_the_new_commercial_fields_after_the_existing_ones(): void
    {
        $keys = array_map(static fn ($field): string => $field->key, $this->target->fields());

        $this->assertSame(['sku', 'name', 'type', 'category', 'brand', 'description', 'active', 'barcode', 'secondary_barcodes', 'unit', 'sale_price_net', 'sale_price_gross', 'purchase_price_net', 'vat_rate'], $keys);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function vatTexts(): iterable
    {
        yield '27 percent' => ['27%', 'standard'];
        yield 'plain 27' => ['27', 'standard'];
        yield '18 percent' => ['18 %', 'reduced_1'];
        yield '5 percent' => ['5%', 'reduced_2'];
        yield 'zero' => ['0%', 'zero'];
        yield 'subject exempt' => ['AAM', 'aam'];
        yield 'subject exempt long' => ['alanyi', 'aam'];
        yield 'activity exempt' => ['TAM', 'tam'];
        yield 'rate code' => ['reduced_1', 'reduced_1'];
    }

    #[DataProvider('vatTexts')]
    public function test_vat_texts_resolve_to_the_core_rate_codes(string $text, string $code): void
    {
        $result = $this->target->apply($this->record(['sale_price_net' => '1000', 'vat_rate' => $text]), $this->context());

        $this->assertSame(ImportOutcome::Created, $result->outcome);
        $this->assertSame($code, Product::query()->firstOrFail()->vat_rate_code);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownVatTexts(): iterable
    {
        yield 'AJT' => ['AJT'];
        yield 'KAH' => ['KAH'];
        yield 'unlisted percent' => ['23%'];
        yield 'free text' => ['special'];
    }

    #[DataProvider('unknownVatTexts')]
    public function test_an_unknown_vat_status_fails_the_row(string $text): void
    {
        $plan = $this->target->plan($this->record(['vat_rate' => $text]), $this->context(ImportMode::Plan));

        $this->assertSame(ImportAction::Invalid, $plan->action);
        $this->assertSame(['unknown_vat_rate@vat_rate'], $this->codes($plan->issues));
        $this->assertSame(0, Product::query()->count());
    }

    public function test_a_row_with_every_commercial_field_is_created_and_a_second_run_is_unchanged(): void
    {
        $record = $this->record([
            'barcode' => '5998000000012',
            'secondary_barcodes' => '4006381333931; 0036000291452',
            'unit' => 'db',
            'sale_price_net' => '1000',
            'purchase_price_net' => '600.4',
            'vat_rate' => '27%',
        ]);

        $created = $this->target->apply($record, $this->context());

        $this->assertSame(ImportOutcome::Created, $created->outcome);
        $product = Product::query()->with('barcodes')->firstOrFail();
        $this->assertSame('pcs', $product->unit);
        $this->assertSame(1000, $product->sale_price_net);
        $this->assertSame(1270, $product->sale_price_gross);
        $this->assertSame(600, $product->purchase_price_net);
        $this->assertSame('HUF', $product->price_currency);
        $this->assertSame('5998000000012', $product->primaryBarcode());
        $this->assertSame(['4006381333931', '0036000291452'], $product->secondaryBarcodes());

        $this->assertSame(ImportAction::Unchanged, $this->target->plan($record, $this->context(ImportMode::Plan))->action);
        $this->assertSame(ImportOutcome::Unchanged, $this->target->apply($record, $this->context())->outcome);
    }

    public function test_a_price_change_is_reported_as_an_update_of_that_field_only(): void
    {
        $this->target->apply($this->record(['sale_price_net' => '1000', 'vat_rate' => '27%', 'unit' => 'kg']), $this->context());

        $plan = $this->target->plan($this->record(['sale_price_net' => '1100', 'unit' => 'kg']), $this->context(ImportMode::Plan));

        $this->assertSame(ImportAction::Update, $plan->action);
        $this->assertSame(['sale_price_net'], $plan->changedFields);

        $this->target->apply($this->record(['sale_price_net' => '1100']), $this->context());
        $this->assertSame(1397, Product::query()->firstOrFail()->sale_price_gross);
    }

    public function test_prices_that_contradict_the_vat_rate_negative_prices_and_bad_amounts_fail(): void
    {
        $mismatch = $this->target->plan($this->record(['sale_price_net' => '1000', 'sale_price_gross' => '1180', 'vat_rate' => '27%']), $this->context(ImportMode::Plan));
        $negative = $this->target->plan($this->record(['purchase_price_net' => '-1']), $this->context(ImportMode::Plan));
        $malformed = $this->target->plan($this->record(['sale_price_net' => '12abc']), $this->context(ImportMode::Plan));

        $this->assertSame(['price_vat_mismatch@sale_price_gross'], $this->codes($mismatch->issues));
        $this->assertSame(['negative_price@purchase_price_net'], $this->codes($negative->issues));
        $this->assertSame(['invalid_price@sale_price_net'], $this->codes($malformed->issues));
        $this->assertSame(0, Product::query()->count());
    }

    public function test_net_and_gross_without_a_vat_rate_are_stored_as_given_and_zero_prices_are_allowed(): void
    {
        $this->target->apply($this->record(['sale_price_net' => '787', 'sale_price_gross' => '1000']), $this->context());
        $this->target->apply($this->record(['sku' => 'P-2', 'sale_price_net' => '0', 'sale_price_gross' => '0', 'purchase_price_net' => '0']), $this->context());

        $first = Product::query()->where('sku', 'P-1')->firstOrFail();
        $this->assertSame([787, 1000, null], [$first->sale_price_net, $first->sale_price_gross, $first->vat_rate_code === null ? null : 1]);
        $this->assertSame([0, 0, 0], [Product::query()->where('sku', 'P-2')->value('sale_price_net'), Product::query()->where('sku', 'P-2')->value('sale_price_gross'), Product::query()->where('sku', 'P-2')->value('purchase_price_net')]);
    }

    public function test_a_row_without_prices_leaves_the_sale_pair_of_a_product_without_vat_unchanged(): void
    {
        $this->target->apply($this->record(['sale_price_net' => '787', 'sale_price_gross' => '1000']), $this->context());

        $purchaseOnly = $this->target->apply($this->record(['purchase_price_net' => '500']), $this->context());
        $this->assertSame(ImportOutcome::Updated, $purchaseOnly->outcome);

        $product = Product::query()->firstOrFail();
        $this->assertSame([787, 1000, 500, null], [$product->sale_price_net, $product->sale_price_gross, $product->purchase_price_net, $product->vat_rate_code]);

        $vatOnly = $this->target->apply($this->record(['vat_rate' => '27%']), $this->context());
        $this->assertSame(ImportOutcome::Updated, $vatOnly->outcome);

        $product->refresh();
        $this->assertSame([787, 1000, 'standard'], [$product->sale_price_net, $product->sale_price_gross, $product->vat_rate_code]);
    }

    public function test_a_vat_only_row_that_contradicts_the_stored_pair_fails(): void
    {
        $this->target->apply($this->record(['sale_price_net' => '1000', 'sale_price_gross' => '1270']), $this->context());

        $plan = $this->target->plan($this->record(['vat_rate' => '5%']), $this->context(ImportMode::Plan));

        $this->assertSame(['price_vat_mismatch@sale_price_gross'], $this->codes($plan->issues));
        $this->assertSame(1270, Product::query()->firstOrFail()->sale_price_gross);
    }

    public function test_a_barcode_owned_by_another_product_fails_the_row_in_the_database_and_in_the_file(): void
    {
        $this->target->apply($this->record(['barcode' => '5998000000012']), $this->context());

        $stored = $this->target->plan($this->record(['sku' => 'P-2', 'barcode' => '5998000000012']), $this->context(ImportMode::Plan));
        $this->assertSame(['duplicate_barcode@barcode'], $this->codes($stored->issues));

        $first = $this->target->plan($this->record(['sku' => 'F-1', 'barcode' => '4006381333931'], 3), $this->context(ImportMode::Plan, 11));
        $second = $this->target->plan($this->record(['sku' => 'F-2', 'secondary_barcodes' => '4006381333931'], 4), $this->context(ImportMode::Plan, 11));
        $again = $this->target->plan($this->record(['sku' => 'F-1', 'barcode' => '4006381333931'], 5), $this->context(ImportMode::Plan, 11));

        $this->assertSame(ImportAction::Create, $first->action);
        $this->assertSame(['duplicate_barcode_in_file@barcode'], $this->codes($second->issues));
        $this->assertSame(ImportAction::Create, $again->action);
    }

    public function test_a_failing_check_digit_is_a_warning_and_the_barcode_is_kept(): void
    {
        $plan = $this->target->plan($this->record(['barcode' => '4006381333932']), $this->context(ImportMode::Plan));

        $this->assertSame(ImportAction::Create, $plan->action);
        $this->assertSame(['barcode_checksum@barcode'], $this->codes($plan->issues));
        $this->assertFalse($plan->hasErrors());

        $this->assertSame(ImportOutcome::Created, $this->target->apply($this->record(['barcode' => '4006381333932']), $this->context())->outcome);
        $this->assertSame('4006381333932', DB::table('catalog_product_barcodes')->value('barcode'));
    }

    public function test_a_float_cell_artefact_keeps_the_digits_and_malformed_barcodes_fail(): void
    {
        $this->target->apply($this->record(['barcode' => '5998000000012.0']), $this->context());
        $this->assertSame('5998000000012', DB::table('catalog_product_barcodes')->value('barcode'));

        $plan = $this->target->plan($this->record(['sku' => 'P-2', 'barcode' => '5.998E+12']), $this->context(ImportMode::Plan));
        $this->assertSame(['invalid_barcode@barcode'], $this->codes($plan->issues));
    }

    public function test_the_barcode_can_stand_in_for_a_missing_sku_only_when_the_option_is_on(): void
    {
        $withoutSku = new ImportRecord(2, ['sku' => null, 'name' => 'Nameless', 'barcode' => '5998000000012']);

        $off = $this->target->plan($withoutSku, $this->context(ImportMode::Plan));
        $this->assertSame(['required_missing@sku'], $this->codes($off->issues));

        $created = $this->target->apply($withoutSku, $this->optioned(['sku_from_barcode' => 'on']));
        $this->assertSame(ImportOutcome::Created, $created->outcome);
        $this->assertSame('5998000000012', Product::query()->firstOrFail()->sku);

        $renamed = $this->target->apply(new ImportRecord(3, ['sku' => null, 'name' => 'Renamed', 'barcode' => '5998000000012']), $this->optioned(['sku_from_barcode' => 'on']));
        $this->assertSame(ImportOutcome::Updated, $renamed->outcome);
        $this->assertSame($created->entityId, $renamed->entityId);
        $this->assertSame(1, Product::query()->count());
    }

    public function test_a_known_barcode_with_another_sku_keeps_the_stored_sku_when_matched_by_barcode(): void
    {
        $this->target->apply($this->record(['sku' => 'OLD-1', 'barcode' => '5998000000012']), $this->context());

        $result = $this->target->apply(new ImportRecord(2, ['sku' => '', 'name' => 'Same item', 'barcode' => '5998000000012']), $this->optioned(['sku_from_barcode' => 'on']));

        $this->assertSame(ImportOutcome::Updated, $result->outcome);
        $this->assertSame('OLD-1', Product::query()->firstOrFail()->sku);
    }

    public function test_an_empty_cell_with_the_clear_option_removes_the_barcode_price_and_vat(): void
    {
        $this->target->apply($this->record(['barcode' => '5998000000012', 'sale_price_net' => '1000', 'vat_rate' => '27%', 'unit' => 'db']), $this->context());

        $this->target->apply($this->record(['barcode' => null, 'sale_price_net' => null, 'sale_price_gross' => null, 'vat_rate' => null, 'unit' => null]), $this->context());

        $product = Product::query()->firstOrFail();
        $this->assertNull($product->sale_price_net);
        $this->assertNull($product->sale_price_gross);
        $this->assertNull($product->vat_rate_code);
        $this->assertNull($product->unit);
        $this->assertSame(0, DB::table('catalog_product_barcodes')->count());
    }

    public function test_the_import_and_the_form_apply_the_same_price_and_barcode_rules(): void
    {
        $this->actingAs($this->manager)
            ->postJson(route('catalog.products.store'), ['sku' => 'P-9', 'name' => 'Form', 'type' => 'finished_good', 'sale_price_net' => '1000', 'sale_price_gross' => '1180', 'vat_rate_code' => 'standard'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale_price_gross');

        $plan = $this->target->plan($this->record(['sale_price_net' => '1000', 'sale_price_gross' => '1180', 'vat_rate' => 'standard']), $this->context(ImportMode::Plan));

        $this->assertSame(['price_vat_mismatch@sale_price_gross'], $this->codes($plan->issues));
    }
}

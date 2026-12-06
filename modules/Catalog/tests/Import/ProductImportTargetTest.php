<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Import;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Catalog\Import\ProductImportTarget;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\ProductInputNormalizer;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProductImportTargetTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $manager;

    private ProductImportTarget $target;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenantId, $this->manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->app->make(Entitlements::class)->assignPlanForTenant($this->tenantId, 'start', actor: 'test');
        $this->actAsTenant($this->tenantId);
        $this->target = $this->app->make(ProductImportTarget::class);
    }

    /**
     * @param  array<string, scalar|null>  $values
     */
    private function record(array $values): ImportRecord
    {
        return new ImportRecord(2, $values);
    }

    private function context(ImportMode $mode = ImportMode::Apply): ImportContext
    {
        return new ImportContext(runId: 7, actorId: null, mode: $mode);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function skuKeys(): iterable
    {
        yield 'case' => ['AB-1', 'ab-1'];
        yield 'accents' => ['Kávé-ÉRTÉK', 'kave-ertek'];
        yield 'surrounding spaces' => ['  X 1  ', 'x 1'];
        yield 'inner spaces are kept' => ['A  B', 'a  b'];
    }

    #[DataProvider('skuKeys')]
    public function test_the_sku_key_folds_case_accents_and_edge_spaces(string $sku, string $expected): void
    {
        $this->assertSame($expected, ProductInputNormalizer::skuKey($sku));
    }

    public function test_the_target_is_registered_with_the_import_tag_and_its_contract_metadata(): void
    {
        $tagged = iterator_to_array($this->app->tagged(ImportTarget::TAG), false);

        $this->assertContains($this->target, $tagged);
        $this->assertSame('products', $this->target->key());
        $this->assertSame('catalog', $this->target->module());
        $this->assertSame('catalog.products.manage', $this->target->requiredPermission());
        $this->assertSame('import.products', $this->target->featureFlag());
        $this->assertSame([['sku'], ['barcode']], $this->target->naturalKeys());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'blank name' => [['name' => ''], 'name'];
        yield 'oversized name' => [['name' => str_repeat('n', 256)], 'name'];
        yield 'oversized sku' => [['sku' => str_repeat('s', 65)], 'sku'];
        yield 'oversized description' => [['description' => str_repeat('d', 5001)], 'description'];
        yield 'unknown type' => [['type' => 'spaceship'], 'type'];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidInputs')]
    public function test_the_form_and_the_import_reject_the_same_input_on_the_same_field(array $override, string $field): void
    {
        $input = array_merge(['sku' => 'P-1', 'name' => 'Alpha', 'type' => 'finished_good', 'description' => null], $override);

        $this->actingAs($this->manager)
            ->postJson(route('catalog.products.store'), $input)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $plan = $this->target->plan($this->record($input), $this->context(ImportMode::Plan));

        $this->assertSame(ImportAction::Invalid, $plan->action);
        $this->assertSame([$field], array_values(array_unique(array_map(static fn ($issue): ?string => $issue->field, $plan->issues))));
        $this->assertSame(0, Product::query()->count());
    }

    public function test_plan_and_apply_agree_and_an_unchanged_row_has_no_side_effects(): void
    {
        $events = 0;
        Event::listen([ProductCreated::class, ProductUpdated::class], static function () use (&$events): void {
            $events++;
        });
        $record = $this->record(['sku' => 'P-1', 'name' => 'Alpha', 'description' => 'Text']);

        $this->assertSame(ImportAction::Create, $this->target->plan($record, $this->context(ImportMode::Plan))->action);

        $created = $this->target->apply($record, $this->context());
        $this->assertSame(ImportOutcome::Created, $created->outcome);
        $this->assertSame(1, $events);

        $this->assertSame(ImportAction::Unchanged, $this->target->plan($record, $this->context(ImportMode::Plan))->action);
        $unchanged = $this->target->apply($record, $this->context());

        $this->assertSame(ImportOutcome::Unchanged, $unchanged->outcome);
        $this->assertSame($created->entityId, $unchanged->entityId);
        $this->assertSame(1, $events);
    }

    public function test_a_rolled_back_dry_run_leaves_no_product_and_no_event(): void
    {
        $events = 0;
        Event::listen(ProductCreated::class, static function () use (&$events): void {
            $events++;
        });

        DB::beginTransaction();

        try {
            $result = $this->target->apply($this->record(['sku' => 'P-1', 'name' => 'Alpha']), $this->context(ImportMode::DryRun));
        } finally {
            DB::rollBack();
        }

        $this->assertSame(ImportOutcome::Created, $result->outcome);
        $this->assertSame(0, Product::query()->count());
        $this->assertSame(0, $events);
    }

    public function test_an_update_keeps_the_stored_sku_and_the_fields_the_file_does_not_carry(): void
    {
        $category = $this->createCategory($this->tenantId, 'Coffee');
        $product = $this->createProduct($this->tenantId, ['sku' => 'Kávé-1', 'name' => 'Old', 'type' => ProductType::RawMaterial, 'description' => 'Keep', 'category_id' => $category->id, 'active' => false]);

        $result = $this->target->apply($this->record(['sku' => 'kave-1', 'name' => 'New']), $this->context());

        $this->assertSame(ImportOutcome::Updated, $result->outcome);
        $fresh = Product::query()->findOrFail($product->id);
        $this->assertSame('Kávé-1', $fresh->sku);
        $this->assertSame('New', $fresh->name);
        $this->assertSame(ProductType::RawMaterial, $fresh->type);
        $this->assertSame('Keep', $fresh->description);
        $this->assertSame($category->id, $fresh->category_id);
        $this->assertFalse($fresh->active);
    }

    public function test_the_import_run_id_reaches_the_events_and_their_audit_context(): void
    {
        $seen = [];
        Event::listen([ProductCreated::class, ProductUpdated::class], static function (ProductCreated|ProductUpdated $event) use (&$seen): void {
            $seen[] = $event->toAuditContext()['import_run_id'] ?? null;
        });

        $this->target->apply($this->record(['sku' => 'P-1', 'name' => 'Alpha']), $this->context());
        $this->target->apply($this->record(['sku' => 'P-1', 'name' => 'Beta']), $this->context());

        $this->assertSame([7, 7], $seen);
    }
}

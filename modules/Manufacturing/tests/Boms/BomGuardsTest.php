<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Boms;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Manufacturing\Contracts\BomDirectory;
use FountainTrade\Manufacturing\Contracts\BomFulfilment;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Services\BomInput;
use FountainTrade\Manufacturing\Services\BomLineInput;
use FountainTrade\Manufacturing\Services\BomWriter;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class BomGuardsTest extends TestCase
{
    use InteractsWithManufacturingTenants;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('manufacturing.boms');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->createProduct($this->tenantId, 'BREAD', 'finished_good');
        $this->createProduct($this->tenantId, 'FLOUR');
        $this->createProduct($this->tenantId, 'YEAST');
    }

    public function test_a_product_cannot_have_two_drafts(): void
    {
        $this->storeBom($this->bomPayload('BREAD'))->assertCreated();

        $this->storeBom($this->bomPayload('BREAD'))->assertJsonValidationErrors('bom');

        $this->assertSame(1, DB::table('manufacturing_boms')->count());
    }

    public function test_a_new_draft_is_allowed_once_the_previous_one_is_active(): void
    {
        $first = (int) $this->storeBom($this->bomPayload('BREAD'))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $first))->assertOk();

        $this->storeBom($this->bomPayload('BREAD'))->assertCreated()->assertJsonPath('bom.version', 2);
        $this->storeBom($this->bomPayload('BREAD'))->assertJsonValidationErrors('bom');
    }

    public function test_a_substitute_must_have_the_same_unit_as_the_component(): void
    {
        DB::table('catalog_products')->where('sku', 'FLOUR')->update(['unit' => 'kg']);
        DB::table('catalog_products')->where('sku', 'YEAST')->update(['unit' => 'pcs']);
        $payload = $this->bomPayload('BREAD', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1', 'substitutes' => [['sku' => 'YEAST', 'ratio' => '1']]]]]);

        $this->storeBom($payload)->assertJsonValidationErrors('lines');
        $this->assertSame(0, DB::table('manufacturing_boms')->count());

        DB::table('catalog_products')->where('sku', 'YEAST')->update(['unit' => ' KG ']);
        $id = (int) $this->storeBom($payload)->assertCreated()->json('bom.id');

        DB::table('catalog_products')->where('sku', 'YEAST')->update(['unit' => 'pcs']);
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $id))->assertJsonValidationErrors('lines');
        $this->assertSame('draft', DB::table('manufacturing_boms')->where('id', $id)->value('status'));
    }

    public function test_the_services_refuse_to_run_when_the_flag_or_the_plan_is_off(): void
    {
        $writer = $this->app->make(BomWriter::class);
        $directory = $this->app->make(BomDirectory::class);
        $input = new BomInput(
            (int) DB::table('catalog_products')->where('sku', 'BREAD')->value('id'),
            '1',
            BomFulfilment::MakeToStock,
            lines: [new BomLineInput((int) DB::table('catalog_products')->where('sku', 'FLOUR')->value('id'), '1')],
        );
        $this->actingAs($this->owner);
        $bom = $writer->create($input, null);
        $writer->activate($bom, null);
        $this->assertNotNull($directory->find($bom->id));

        $this->disableFeature('manufacturing.boms');

        $this->assertNull($directory->find($bom->id));
        $this->assertNull($directory->activeFor($bom->product_id));
        $this->assertSame([], $directory->whereUsed((int) DB::table('catalog_products')->where('sku', 'FLOUR')->value('id')));
        $this->assertRefused(static fn () => $writer->create($input, null));
        $this->assertRefused(static fn () => $writer->archive($bom, null));
        $this->assertRefused(static fn () => $writer->newVersion($bom, null));
        $this->assertSame(1, DB::table('manufacturing_boms')->count());
    }

    public function test_a_plan_without_the_module_is_refused_at_the_service_level(): void
    {
        [$startTenant, $startOwner] = $this->tenantWithMember(SystemRole::Owner, PlanSlug::Start);
        $this->actAsTenant($startTenant);
        $this->createProduct($startTenant, 'S-OUT', 'finished_good');
        $this->createProduct($startTenant, 'S-IN');
        $input = new BomInput(
            (int) DB::table('catalog_products')->where('sku', 'S-OUT')->value('id'),
            '1',
            BomFulfilment::MakeToStock,
            lines: [new BomLineInput((int) DB::table('catalog_products')->where('sku', 'S-IN')->value('id'), '1')],
        );
        $writer = $this->app->make(BomWriter::class);
        $this->actingAs($startOwner);

        $this->assertRefused(static fn () => $writer->create($input, null));
        $this->assertNull($this->app->make(BomDirectory::class)->activeFor($input->productId));
    }

    public function test_an_oversized_active_graph_is_refused_with_a_clear_error(): void
    {
        $pending = (int) $this->storeBom($this->bomPayload('BREAD'))->assertCreated()->json('bom.id');
        $big = (int) DB::table('manufacturing_boms')->insertGetId([
            'tenant_id' => $this->tenantId, 'product_id' => 999_999, 'version' => 1, 'status' => 'active', 'output_quantity' => '1.000',
            'valid_from' => '2026-01-01', 'fulfilment' => 'make_to_stock', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (array_chunk(range(1, 50_001), 5_000) as $chunk) {
            DB::table('manufacturing_bom_lines')->insert(array_map(fn (int $number): array => [
                'tenant_id' => $this->tenantId, 'bom_id' => $big, 'line_no' => $number, 'component_product_id' => 2_000_000 + $number,
                'quantity' => '1.000', 'loss_basis_points' => 0, 'created_at' => now(), 'updated_at' => now(),
            ], $chunk));
        }

        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $pending))->assertJsonValidationErrors('lines');
        $this->assertSame('draft', DB::table('manufacturing_boms')->where('id', $pending)->value('status'));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return TestResponse<JsonResponse>
     */
    private function storeBom(array $payload): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $payload);
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
        } catch (InvalidProduction $exception) {
            $this->assertSame('feature_disabled', $exception->reason);

            return;
        }

        $this->fail('The service ran although the module is off.');
    }
}

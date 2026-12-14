<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Tests\Boms;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Manufacturing\Contracts\BomDirectory;
use FountainTrade\Manufacturing\Tests\Concerns\InteractsWithManufacturingTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BomManagementTest extends TestCase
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
        $this->createProduct($this->tenantId, 'DOUGH', 'semi_finished');
    }

    public function test_a_draft_is_created_with_exact_quantities_and_lines(): void
    {
        $response = $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD', [
            'output_quantity' => '2',
            'name' => 'Bread',
            'lines' => [
                ['component_sku' => 'FLOUR', 'quantity' => '0,5', 'loss_percent' => '2,5', 'substitutes' => [['sku' => 'YEAST', 'ratio' => '1,1']]],
                ['component_sku' => 'YEAST', 'quantity' => '0.007'],
            ],
        ]))->assertCreated();

        $response->assertJsonPath('bom.status', 'draft')
            ->assertJsonPath('bom.version', 1)
            ->assertJsonPath('bom.output_quantity', '2.000')
            ->assertJsonPath('bom.lines.0.quantity', '0.500')
            ->assertJsonPath('bom.lines.0.loss_percent', '2.50')
            ->assertJsonPath('bom.lines.0.substitutes.0.ratio', '1.1000')
            ->assertJsonPath('bom.lines.1.quantity', '0.007');
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'manufacturing.bom.created')->count());
    }

    public function test_invalid_boms_are_rejected_without_writing(): void
    {
        $post = fn (array $payload) => $this->actingAs($this->owner)->postJson(route('manufacturing.boms.store'), $payload);

        $post($this->bomPayload('NOPE'))->assertJsonValidationErrors('lines');
        $post($this->bomPayload('BREAD', ['lines' => [['component_sku' => 'GHOST', 'quantity' => '1']]]))->assertJsonValidationErrors('lines');
        $post($this->bomPayload('BREAD', ['lines' => [['component_sku' => 'BREAD', 'quantity' => '1']]]))->assertJsonValidationErrors('lines');
        $post($this->bomPayload('BREAD', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1'], ['component_sku' => 'FLOUR', 'quantity' => '2']]]))->assertJsonValidationErrors('lines');
        $post($this->bomPayload('BREAD', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '0']]]))->assertJsonValidationErrors('lines');
        $post($this->bomPayload('BREAD', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1,2345']]]))->assertJsonValidationErrors('quantity');
        $post($this->bomPayload('BREAD', ['output_quantity' => '0']))->assertJsonValidationErrors('quantity');
        $post($this->bomPayload('BREAD', ['valid_from' => '2026-05-02', 'valid_to' => '2026-05-01']))->assertJsonValidationErrors('valid_from');
        $post($this->bomPayload('BREAD', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1', 'substitutes' => [['sku' => 'FLOUR', 'ratio' => '1']]]]]))->assertJsonValidationErrors('lines');
        $this->assertSame(0, DB::table('manufacturing_boms')->count());
    }

    public function test_an_activated_version_cannot_be_edited_and_a_new_version_closes_the_previous_one(): void
    {
        $first = $this->createBom('BREAD', ['valid_from' => '2026-01-01']);
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $first))->assertOk()->assertJsonPath('bom.status', 'active');
        $this->actingAs($this->owner)->putJson(route('manufacturing.boms.update', $first), $this->bomPayload('BREAD'))->assertJsonValidationErrors('bom');
        $this->actingAs($this->owner)->deleteJson(route('manufacturing.boms.destroy', $first))->assertJsonValidationErrors('bom');

        $second = $this->actingAs($this->owner)->postJson(route('manufacturing.boms.versions.store', $first))->assertCreated()->json('bom.id');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.versions.store', $first))->assertJsonValidationErrors('bom');
        $this->actingAs($this->owner)->putJson(route('manufacturing.boms.update', $second), $this->bomPayload('BREAD', ['valid_from' => '2026-06-01', 'lines' => [['component_sku' => 'FLOUR', 'quantity' => '0,6']]]))->assertOk();
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $second))->assertOk()->assertJsonPath('bom.version', 2);

        $this->assertSame('2026-05-31', DB::table('manufacturing_boms')->where('id', $first)->value('valid_to'));
        $directory = $this->app->make(BomDirectory::class);
        $this->assertSame(1, $directory->activeFor($this->productId('BREAD'), CarbonImmutable::parse('2026-05-31'))?->version);
        $this->assertSame(2, $directory->activeFor($this->productId('BREAD'), CarbonImmutable::parse('2026-06-01'))?->version);
        $this->assertNull($directory->activeFor($this->productId('BREAD'), CarbonImmutable::parse('2025-12-31')));
    }

    public function test_a_version_cannot_start_before_the_active_one(): void
    {
        $first = $this->createBom('BREAD', ['valid_from' => '2026-03-01']);
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $first))->assertOk();
        $second = $this->actingAs($this->owner)->postJson(route('manufacturing.boms.versions.store', $first))->json('bom.id');
        $this->actingAs($this->owner)->putJson(route('manufacturing.boms.update', $second), $this->bomPayload('BREAD', ['valid_from' => '2026-03-01']))->assertOk();

        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $second))->assertJsonValidationErrors('valid_from');
        $this->assertSame('active', DB::table('manufacturing_boms')->where('id', $first)->value('status'));
        $this->assertNull(DB::table('manufacturing_boms')->where('id', $first)->value('valid_to'));
    }

    public function test_activation_needs_usable_products_and_lines(): void
    {
        $bom = $this->createBom('BREAD');
        DB::table('catalog_products')->where('sku', 'FLOUR')->update(['deleted_at' => now()]);

        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bom))->assertJsonValidationErrors('lines');
        $this->assertSame('draft', DB::table('manufacturing_boms')->where('id', $bom)->value('status'));
    }

    public function test_cycles_between_active_boms_are_refused(): void
    {
        $dough = $this->createBom('DOUGH', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1']]]);
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $dough))->assertOk();
        $bread = $this->createBom('BREAD', ['lines' => [['component_sku' => 'DOUGH', 'quantity' => '1']]]);
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bread))->assertOk();

        $loop = $this->createBom('FLOUR', ['lines' => [['component_sku' => 'BREAD', 'quantity' => '1']]]);

        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $loop))->assertJsonValidationErrors('lines');
        $this->assertSame('draft', DB::table('manufacturing_boms')->where('id', $loop)->value('status'));
    }

    public function test_an_activation_waits_for_the_tenant_wide_lock_and_is_refused_when_it_stays_held(): void
    {
        $bom = $this->createBom('DOUGH', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1']]]);
        $holder = DB::connectUsing('activation-lock-holder', (array) config('database.connections.'.config('database.default')), true);
        $name = 'manufacturing.bom-activation.'.$this->tenantId;
        $this->assertSame(1, (int) $holder->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$name])->acquired);

        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bom))->assertStatus(422);
        $this->assertSame('draft', DB::table('manufacturing_boms')->where('id', $bom)->value('status'));

        $holder->selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bom))->assertOk();
    }

    public function test_a_substitute_that_would_close_a_cycle_is_refused(): void
    {
        $bread = $this->createBom('BREAD', ['lines' => [['component_sku' => 'DOUGH', 'quantity' => '1']]]);
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bread))->assertOk();
        $dough = $this->createBom('DOUGH', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1', 'substitutes' => [['sku' => 'BREAD', 'ratio' => '1']]]]]);

        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $dough))->assertJsonValidationErrors('lines');
    }

    public function test_only_a_draft_can_be_deleted_and_an_active_one_can_be_archived(): void
    {
        $draft = $this->createBom('BREAD');
        $this->actingAs($this->owner)->deleteJson(route('manufacturing.boms.destroy', $draft))->assertOk();
        $this->assertSame(0, DB::table('manufacturing_bom_lines')->count());

        $bom = $this->createBom('BREAD');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.archive', $bom))->assertJsonValidationErrors('bom');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bom))->assertOk();
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.archive', $bom))->assertOk()->assertJsonPath('bom.status', 'archived');
        $this->assertNull($this->app->make(BomDirectory::class)->activeFor($this->productId('BREAD')));
        $this->assertSame(['manufacturing.bom.created', 'manufacturing.bom.deleted', 'manufacturing.bom.created', 'manufacturing.bom.activated', 'manufacturing.bom.archived'], DB::table('core_audit_logs')->orderBy('id')->pluck('action')->filter(static fn (string $action): bool => str_starts_with($action, 'manufacturing.bom'))->values()->all());
    }

    public function test_the_list_filters_flags_archived_components_and_finds_where_a_component_is_used(): void
    {
        $bread = $this->createBom('BREAD');
        $this->actingAs($this->owner)->postJson(route('manufacturing.boms.activate', $bread))->assertOk();
        $this->createBom('DOUGH', ['lines' => [['component_sku' => 'YEAST', 'quantity' => '1']]]);
        DB::table('catalog_products')->where('sku', 'FLOUR')->update(['deleted_at' => now()]);

        $list = $this->actingAs($this->owner)->getJson(route('manufacturing.boms.index'))->assertOk();
        $list->assertJsonCount(2, 'boms')->assertJsonPath('pagination.total', 2);
        $flagged = collect((array) $list->json('boms'))->firstWhere('product.sku', 'BREAD');
        $this->assertTrue($flagged['has_archived_component']);
        $this->assertSame(1, $flagged['lines_count']);

        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.index', ['status' => 'draft']))->assertJsonCount(1, 'boms')->assertJsonPath('boms.0.product.sku', 'DOUGH');
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.index', ['q' => 'DOUGH']))->assertJsonCount(1, 'boms');
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.where-used', ['sku' => 'YEAST']))->assertJsonCount(1, 'boms')->assertJsonPath('boms.0.product.sku', 'DOUGH');
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.where-used', ['sku' => 'NOPE']))->assertJsonCount(0, 'boms');
    }

    public function test_the_list_query_count_does_not_grow_with_the_number_of_boms(): void
    {
        $this->createBom('BREAD');
        DB::enableQueryLog();
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.index'))->assertOk();
        $small = count(DB::getQueryLog());

        foreach (range(1, 6) as $index) {
            $this->createProduct($this->tenantId, 'P'.$index, 'finished_good');
            $this->createBom('P'.$index);
        }

        DB::flushQueryLog();
        $this->actingAs($this->owner)->getJson(route('manufacturing.boms.index'))->assertOk();

        $this->assertSame($small, count(DB::getQueryLog()));
    }

    public function test_another_tenant_cannot_see_or_change_the_boms_and_cannot_use_foreign_products(): void
    {
        $bom = $this->createBom('BREAD');
        [$otherTenant, $other] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->createProduct($otherTenant, 'OWN', 'finished_good');

        $this->actingAs($other)->getJson(route('manufacturing.boms.show', $bom))->assertNotFound();
        $this->actingAs($other)->postJson(route('manufacturing.boms.activate', $bom))->assertNotFound();
        $this->actingAs($other)->deleteJson(route('manufacturing.boms.destroy', $bom))->assertNotFound();
        $this->actingAs($other)->getJson(route('manufacturing.boms.index'))->assertJsonCount(0, 'boms');
        $this->actingAs($other)->postJson(route('manufacturing.boms.store'), $this->bomPayload('OWN'))->assertJsonValidationErrors('lines');
        $this->assertSame(1, DB::table('manufacturing_boms')->count());
    }

    public function test_a_manager_can_manage_boms_and_an_accountant_cannot_even_view_them(): void
    {
        $manager = $this->addMember($this->tenantId, SystemRole::Manager);
        $accountant = $this->addMember($this->tenantId, SystemRole::Accountant);
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);

        $this->actingAs($manager)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD'))->assertCreated();
        $this->actingAs($manager)->getJson(route('manufacturing.boms.index'))->assertOk();
        $this->actingAs($accountant)->getJson(route('manufacturing.boms.index'))->assertForbidden();
        $this->actingAs($accountant)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD'))->assertForbidden();
        $this->actingAs($cashier)->getJson(route('manufacturing.boms.index'))->assertForbidden();
        $this->actingAs($cashier)->postJson(route('manufacturing.boms.store'), $this->bomPayload('BREAD'))->assertForbidden();
    }

    public function test_the_pages_render_and_the_routes_are_hidden_when_the_flag_is_off(): void
    {
        $bom = $this->createBom('BREAD');

        $this->actingAs($this->owner)->get(route('manufacturing.boms.index'))->assertOk();
        $this->actingAs($this->owner)->get(route('manufacturing.boms.create'))->assertOk();
        $this->actingAs($this->owner)->get(route('manufacturing.boms.show', $bom))->assertOk();

        $this->disableFeature('manufacturing.boms');
        $this->actingAs($this->owner)->get(route('manufacturing.boms.index'))->assertNotFound();
    }

    public function test_the_directory_contract_needs_a_tenant_context_and_finds_users_of_a_substitute(): void
    {
        $this->createBom('DOUGH', ['lines' => [['component_sku' => 'FLOUR', 'quantity' => '1', 'substitutes' => [['sku' => 'YEAST', 'ratio' => '1']]]]]);

        $this->assertCount(1, $this->app->make(BomDirectory::class)->whereUsed($this->productId('YEAST')));

        $this->app->make(ManagesTenantContext::class)->clear();
        $this->expectException(MissingTenantContext::class);
        $this->app->make(BomDirectory::class)->find(1);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createBom(string $product, array $overrides = []): int
    {
        return (int) $this->actingAs($this->owner)
            ->postJson(route('manufacturing.boms.store'), $this->bomPayload($product, $overrides))
            ->assertCreated()
            ->json('bom.id');
    }

    private function productId(string $sku): int
    {
        return (int) DB::table('catalog_products')->where('sku', $sku)->where('tenant_id', $this->tenantId)->value('id');
    }
}

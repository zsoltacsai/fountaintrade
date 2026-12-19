<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Jobs\PublishProducts;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Models\PublishSelection;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class PublishRulesTest extends TestCase
{
    use InteractsWithCatalogProducts;
    use InteractsWithChannelsTenants;
    use InteractsWithConnections;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareConnections();
        $this->enableFeature('channels.product-publish');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->owner);
        Queue::fake();

        $this->connectionId = $this->connectionIn(ConnectionStatus::Active)->id;
    }

    private function url(string $path = 'publish/rules'): string
    {
        return '/app/channels/connections/'.$this->connectionId.'/'.$path;
    }

    private function category(string $name): int
    {
        return (int) DB::table('catalog_categories')->insertGetId([
            'tenant_id' => $this->tenantId,
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function inCategory(int $productId, int $categoryId): void
    {
        DB::table('catalog_products')->where('id', $productId)->update(['category_id' => $categoryId]);
    }

    private function link(int $productId): ?ProductLink
    {
        return ProductLink::query()->where('product_id', $productId)->first();
    }

    public function test_by_default_nothing_is_selected_and_nothing_is_published(): void
    {
        $this->catalogProduct($this->tenantId, 'A');
        $this->catalogProduct($this->tenantId, 'B');

        $this->actingAs($this->owner)->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.selected', 0)
            ->assertJsonPath('summary.to_create', 0)
            ->assertJsonPath('connection.auto', false)
            ->assertJsonPath('connection.scope', 'selected')
            ->assertJsonPath('rows.0.selected', false)
            ->assertJsonPath('rows.0.reasons', ['not_selected']);

        $this->actingAs($this->owner)->postJson($this->url('publish/start'))->assertStatus(202)->assertJsonPath('requested', 0);
        $this->assertSame(0, ProductLink::query()->count());
    }

    public function test_adding_products_selects_them_and_the_preview_counts_what_will_be_created(): void
    {
        $a = $this->catalogProduct($this->tenantId, 'A');
        $this->catalogProduct($this->tenantId, 'B');

        $this->actingAs($this->owner)->postJson($this->url('publish/selection'), ['action' => 'add', 'product_ids' => [$a]])
            ->assertOk()
            ->assertJsonPath('changed', 1)
            ->assertJsonPath('summary.selected', 1)
            ->assertJsonPath('summary.to_create', 1);
    }

    public function test_the_start_sends_the_selected_products_in_batches_of_one_hundred(): void
    {
        $this->actingAs($this->owner)->postJson($this->url('publish/scope'), ['scope' => 'all'])->assertOk();

        for ($i = 1; $i <= 105; $i++) {
            $this->catalogProduct($this->tenantId, sprintf('P-%03d', $i));
        }

        $first = $this->actingAs($this->owner)->postJson($this->url('publish/start'))->assertStatus(202);
        $first->assertJsonPath('requested', 100)->assertJsonPath('result.reserved', 100);
        $this->assertNotNull($first->json('next_cursor'));

        $second = $this->actingAs($this->owner)->postJson($this->url('publish/start'), ['after' => $first->json('next_cursor')])->assertStatus(202);
        $second->assertJsonPath('requested', 5)->assertJsonPath('result.reserved', 5)->assertJsonPath('next_cursor', null);

        $this->assertSame(105, ProductLink::query()->where('status', LinkStatus::Publishing->value)->count());
        Queue::assertPushed(PublishProducts::class);

        $again = $this->actingAs($this->owner)->postJson($this->url('publish/start'))->assertStatus(202);
        $this->assertSame(105, ProductLink::query()->count());
        $this->assertSame(0, $again->json('result.reserved'));
    }

    public function test_a_category_rule_limits_the_default_and_exclusions_win(): void
    {
        $coffee = $this->category('Coffee');
        $tea = $this->category('Tea');
        $espresso = $this->catalogProduct($this->tenantId, 'ESP');
        $latte = $this->catalogProduct($this->tenantId, 'LAT');
        $green = $this->catalogProduct($this->tenantId, 'GRN');
        $this->inCategory($espresso, $coffee);
        $this->inCategory($latte, $coffee);
        $this->inCategory($green, $tea);

        $this->actingAs($this->owner)->postJson($this->url('publish/scope'), ['scope' => 'all', 'category_ids' => [$coffee]])
            ->assertOk()
            ->assertJsonPath('summary.selected', 2);
        $this->actingAs($this->owner)->postJson($this->url('publish/selection'), ['action' => 'remove', 'product_ids' => [$latte]])
            ->assertOk()
            ->assertJsonPath('summary.selected', 1);

        $this->actingAs($this->owner)->postJson($this->url('publish/start'))->assertStatus(202)->assertJsonPath('requested', 1);
        $this->assertNotNull($this->link($espresso));
        $this->assertNull($this->link($latte));
        $this->assertNull($this->link($green));
    }

    public function test_taking_a_published_product_out_stops_its_sync_but_keeps_the_store_link(): void
    {
        $a = $this->catalogProduct($this->tenantId, 'A');
        $this->actingAs($this->owner)->postJson($this->url('publish/selection'), ['action' => 'add', 'product_ids' => [$a]])->assertOk();
        $this->actingAs($this->owner)->postJson($this->url('publish/start'))->assertStatus(202);
        $link = $this->link($a);
        $link->forceFill(['status' => LinkStatus::Linked, 'external_id' => 'remote-1'])->save();

        $this->actingAs($this->owner)->postJson($this->url('publish/selection'), ['action' => 'remove', 'product_ids' => [$a]])->assertOk();

        $this->assertSame(LinkStatus::Excluded, $this->link($a)->status);
        $this->assertSame('remote-1', $this->link($a)->external_id);

        $this->actingAs($this->owner)->postJson($this->url('publish/selection'), ['action' => 'add', 'product_ids' => [$a]])->assertOk();

        $this->assertSame(LinkStatus::Linked, $this->link($a)->status);
        $this->assertSame('remote-1', $this->link($a)->external_id);
    }

    public function test_products_linked_by_matching_are_never_touched_by_the_rules(): void
    {
        $a = $this->catalogProduct($this->tenantId, 'A');
        ProductLink::query()->create([
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'product_id' => $a,
            'external_id' => 'remote-9',
            'status' => LinkStatus::Linked,
            'matched_by' => 'sku',
        ]);
        $this->actingAs($this->owner)->postJson($this->url('publish/scope'), ['scope' => 'all'])->assertOk()->assertJsonPath('summary.matched', 1);

        $this->actingAs($this->owner)->postJson($this->url('publish/start'))->assertStatus(202)->assertJsonPath('requested', 0);
        $this->actingAs($this->owner)->postJson($this->url('publish/selection'), ['action' => 'remove', 'product_ids' => [$a]])->assertOk();

        $this->assertSame(LinkStatus::Linked, $this->link($a)->status);
    }

    public function test_the_problems_filter_lists_selected_products_with_a_conflict(): void
    {
        $a = $this->catalogProduct($this->tenantId, 'A');
        $this->catalogProduct($this->tenantId, 'B');
        $this->actingAs($this->owner)->postJson($this->url('publish/scope'), ['scope' => 'all'])->assertOk();
        ProductLink::query()->create([
            'tenant_id' => $this->tenantId,
            'connection_id' => $this->connectionId,
            'product_id' => $a,
            'status' => LinkStatus::Conflict,
            'matched_by' => 'publish',
            'warning' => 'sku_taken',
        ]);

        $response = $this->actingAs($this->owner)->getJson($this->url('publish/rules?problems=1'))->assertOk();

        $this->assertSame([$a], array_column($response->json('rows'), 'id'));
        $response->assertJsonPath('rows.0.reasons', ['sku_taken'])->assertJsonPath('summary.problems', 1);
    }

    public function test_a_product_without_a_sku_is_reported_as_a_problem(): void
    {
        $this->catalogProduct($this->tenantId, '');
        $this->actingAs($this->owner)->postJson($this->url('publish/scope'), ['scope' => 'all'])->assertOk()->assertJsonPath('summary.problems', 1);

        $this->actingAs($this->owner)->getJson($this->url('publish/rules?problems=1'))->assertOk()->assertJsonPath('rows.0.reasons', ['sku_missing']);
    }

    public function test_the_automatic_publish_is_off_by_default_and_follows_the_rule_when_on(): void
    {
        $this->actingAs($this->owner)->postJson($this->url('publish/scope'), ['scope' => 'all'])->assertOk();
        $first = $this->catalogProduct($this->tenantId, 'FIRST');
        $this->fireCreated($first);

        $this->assertNull($this->link($first));

        $this->actingAs($this->owner)->postJson($this->url('publish/auto'), ['auto' => true])->assertOk();
        $second = $this->catalogProduct($this->tenantId, 'SECOND');
        $this->fireCreated($second);

        $this->assertSame(LinkStatus::Publishing, $this->link($second)->status);
        $this->assertNull($this->link($first));

        $this->actingAs($this->owner)->postJson($this->url('publish/scope'), ['scope' => 'selected'])->assertOk();
        $third = $this->catalogProduct($this->tenantId, 'THIRD');
        $this->fireCreated($third);

        $this->assertNull($this->link($third));
    }

    public function test_the_automatic_publish_is_skipped_when_the_flag_is_off(): void
    {
        $this->actingAs($this->owner)->postJson($this->url('publish/scope'), ['scope' => 'all'])->assertOk();
        $this->actingAs($this->owner)->postJson($this->url('publish/auto'), ['auto' => true])->assertOk();
        $this->disableFeature('channels.product-publish');
        $product = $this->catalogProduct($this->tenantId, 'FLAGGED');

        $this->fireCreated($product);

        $this->assertNull($this->link($product));
    }

    public function test_validation_and_limits(): void
    {
        $this->actingAs($this->owner)->postJson($this->url('publish/selection'), ['action' => 'add', 'product_ids' => []])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson($this->url('publish/selection'), ['action' => 'add', 'product_ids' => range(1, 501)])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson($this->url('publish/selection'), ['action' => 'bogus', 'product_ids' => [1]])->assertUnprocessable()->assertJsonPath('reason', 'invalid_action');
        $this->actingAs($this->owner)->postJson($this->url('publish/scope'), ['scope' => 'nonsense'])->assertUnprocessable()->assertJsonPath('reason', 'invalid_scope');
        $this->actingAs($this->owner)->postJson($this->url('publish/scope'), ['scope' => 'all', 'category_ids' => [999999]])->assertUnprocessable()->assertJsonPath('reason', 'invalid_category');
    }

    public function test_a_cashier_cannot_view_and_another_tenant_cannot_reach_the_connection(): void
    {
        $a = $this->catalogProduct($this->tenantId, 'A');
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->getJson($this->url())->assertForbidden();
        $this->actingAs($cashier)->postJson($this->url('publish/selection'), ['action' => 'add', 'product_ids' => [$a]])->assertForbidden();

        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherOwner);

        $this->actingAs($otherOwner)->getJson($this->url())->assertNotFound();
        $this->actingAs($otherOwner)->postJson($this->url('publish/selection'), ['action' => 'add', 'product_ids' => [$a]])->assertNotFound();
        $this->actingAs($otherOwner)->postJson($this->url('publish/scope'), ['scope' => 'all'])->assertNotFound();
        $this->actingAs($otherOwner)->postJson($this->url('publish/auto'), ['auto' => true])->assertNotFound();
        $this->actingAs($otherOwner)->postJson($this->url('publish/start'))->assertNotFound();

        $this->assertSame(0, PublishSelection::query()->withoutGlobalScopes()->count());
        $this->assertSame('selected', Connection::query()->withoutGlobalScopes()->find($this->connectionId)->publish_scope);
        $this->assertFalse((bool) Connection::query()->withoutGlobalScopes()->find($this->connectionId)->publish_auto);
    }

    public function test_foreign_product_ids_are_ignored(): void
    {
        [$other] = $this->tenantWithMember();
        $foreign = $this->catalogProduct($other, 'FOREIGN');

        $this->actingAs($this->owner)->postJson($this->url('publish/selection'), ['action' => 'add', 'product_ids' => [$foreign]])
            ->assertOk()
            ->assertJsonPath('changed', 0);
        $this->assertSame(0, PublishSelection::query()->withoutGlobalScopes()->count());
    }

    public function test_a_disabled_flag_hides_the_endpoints(): void
    {
        $this->disableFeature('channels.product-publish');

        $this->actingAs($this->owner)->getJson($this->url())->assertNotFound();
        $this->actingAs($this->owner)->postJson($this->url('publish/start'))->assertNotFound();
    }

    private function fireCreated(int $productId): void
    {
        event(new ProductCreated($this->tenantId, $productId, 'X', 'Product', ProductType::RawMaterial, null, CarbonImmutable::now()));
    }
}

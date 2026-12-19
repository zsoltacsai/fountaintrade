<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use App\Models\User;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\ChannelsFeeds\Models\FeedSelection;
use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use SimpleXMLElement;
use Tests\TestCase;

final class FeedSelectionTest extends TestCase
{
    use FeedsFixtures;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    private int $profileId;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('channels.feeds');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $this->tenantId, 'key' => 'feeds-selection-'.$this->tenantId]]);
        $this->actingAs($this->owner);

        $created = $this->app->make(FeedProfiles::class)->create('Main feed', 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg');
        $this->profileId = $created->id;
        $this->url = $created->url;
    }

    /**
     * @return list<string>
     */
    private function served(?string $url = null): array
    {
        $response = $this->get($url ?? $this->url);
        $response->assertOk();
        $ids = [];

        foreach ((new SimpleXMLElement($response->streamedContent()))->channel->item as $item) {
            $ids[] = (string) $item->children('g', true)->id;
        }

        sort($ids);

        return $ids;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function bySku(array $rows): array
    {
        $indexed = [];

        foreach ($rows as $row) {
            $indexed[(string) $row['sku']] = $row;
        }

        return $indexed;
    }

    private function category(int $tenantId, string $name): int
    {
        return (int) DB::table('catalog_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function inCategory(int $productId, int $categoryId): void
    {
        DB::table('catalog_products')->where('id', $productId)->update(['category_id' => $categoryId]);
    }

    public function test_by_default_every_active_product_is_in_the_feed(): void
    {
        $this->product($this->tenantId, 'A', 1000);
        $this->product($this->tenantId, 'B', 2000);
        $this->product($this->tenantId, 'OLD', 3000, active: false);

        $this->assertSame(['A', 'B'], $this->served());
        $this->actingAs($this->owner)->getJson(route('channels.feeds.products', $this->profileId))
            ->assertOk()
            ->assertJsonPath('summary.in_feed', 2)->assertJsonPath('summary.left_out', 0)->assertJsonPath('summary.total', 2)
            ->assertJsonCount(2, 'rows');
    }

    public function test_removing_products_leaves_them_out_and_the_counters_follow(): void
    {
        $a = $this->product($this->tenantId, 'A', 1000);
        $this->product($this->tenantId, 'B', 2000);

        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'remove', 'product_ids' => [$a]])
            ->assertOk()
            ->assertJsonPath('changed', 1)
            ->assertJsonPath('summary.in_feed', 1)->assertJsonPath('summary.left_out', 1)->assertJsonPath('summary.total', 2);

        $this->assertSame(['B'], $this->served());
    }

    public function test_the_selected_scope_serves_only_included_products(): void
    {
        $a = $this->product($this->tenantId, 'A', 1000);
        $this->product($this->tenantId, 'B', 2000);

        $this->actingAs($this->owner)->postJson(route('channels.feeds.scope', $this->profileId), ['scope' => 'selected'])->assertOk()
            ->assertJsonPath('summary.in_feed', 0)->assertJsonPath('summary.left_out', 2)->assertJsonPath('summary.total', 2);
        $this->assertSame([], $this->served());

        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'add', 'product_ids' => [$a]])
            ->assertOk()
            ->assertJsonPath('summary.in_feed', 1)->assertJsonPath('summary.left_out', 1)->assertJsonPath('summary.total', 2);
        $this->assertSame(['A'], $this->served());
    }

    public function test_a_category_rule_limits_the_default_and_exclusions_still_win(): void
    {
        $coffee = $this->category($this->tenantId, 'Coffee');
        $tea = $this->category($this->tenantId, 'Tea');
        $espresso = $this->product($this->tenantId, 'ESP', 1000);
        $latte = $this->product($this->tenantId, 'LAT', 1000);
        $green = $this->product($this->tenantId, 'GRN', 1000);
        $this->inCategory($espresso, $coffee);
        $this->inCategory($latte, $coffee);
        $this->inCategory($green, $tea);

        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.scope', $this->profileId), ['scope' => 'all', 'category_ids' => [$coffee]])
            ->assertOk()
            ->assertJsonPath('summary.in_feed', 2)->assertJsonPath('summary.left_out', 1)->assertJsonPath('summary.total', 3);
        $this->assertSame(['ESP', 'LAT'], $this->served());

        $this->actingAs($this->owner)->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'remove', 'product_ids' => [$latte]])->assertOk()
            ->assertJsonPath('summary.in_feed', 1)->assertJsonPath('summary.left_out', 2)->assertJsonPath('summary.total', 3);
        $this->assertSame(['ESP'], $this->served());
    }

    public function test_an_unknown_category_is_rejected(): void
    {
        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.scope', $this->profileId), ['scope' => 'all', 'category_ids' => [999999]])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'invalid_category');
        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.scope', $this->profileId), ['scope' => 'nonsense'])
            ->assertUnprocessable();
    }

    public function test_acting_on_everything_matching_the_filter_and_undoing_it(): void
    {
        $coffee = $this->category($this->tenantId, 'Coffee');
        $espresso = $this->product($this->tenantId, 'ESP', 1000, name: 'Espresso');
        $this->product($this->tenantId, 'TEA', 1000, name: 'Green tea');
        $this->inCategory($espresso, $coffee);

        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.selection.filter', $this->profileId), ['action' => 'remove', 'term' => 'espresso'])
            ->assertOk()
            ->assertJsonPath('changed', 1)
            ->assertJsonPath('summary.in_feed', 1);
        $this->assertSame(['TEA'], $this->served());

        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.selection.filter', $this->profileId), ['action' => 'reset', 'category_id' => $coffee])
            ->assertOk()
            ->assertJsonPath('summary.in_feed', 2);
        $this->assertSame(['ESP', 'TEA'], $this->served());
        $this->assertSame(0, FeedSelection::query()->count());
    }

    public function test_the_listing_marks_every_row_and_pages_by_cursor(): void
    {
        for ($i = 1; $i <= 52; $i++) {
            $this->product($this->tenantId, sprintf('P-%02d', $i), 1000);
        }

        $first = $this->actingAs($this->owner)->getJson(route('channels.feeds.products', $this->profileId))->assertOk();
        $first->assertJsonCount(50, 'rows')->assertJsonPath('summary.total', 52);
        $cursor = $first->json('next_cursor');
        $this->assertNotNull($cursor);

        $this->actingAs($this->owner)->getJson(route('channels.feeds.products', ['profile' => $this->profileId, 'after' => $cursor]))
            ->assertOk()
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('next_cursor', null)
            ->assertJsonPath('rows.0.in_feed', true);
    }

    public function test_the_listing_explains_why_a_product_is_not_in_the_feed(): void
    {
        $this->product($this->tenantId, 'OK', 1000, barcode: '5901234123457');
        $this->product($this->tenantId, 'NOGTIN', 1000);
        $this->product($this->tenantId, 'NOPRICE', null);
        $this->product($this->tenantId, 'USD', 1000, 'USD');
        $this->product($this->tenantId, str_repeat('L', 51), 1000);
        $removed = $this->product($this->tenantId, 'REMOVED', 1000, barcode: '5901234123457');
        $this->actingAs($this->owner)->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'remove', 'product_ids' => [$removed]])->assertOk();

        $rows = $this->bySku($this->actingAs($this->owner)->getJson(route('channels.feeds.products', $this->profileId))->assertOk()->json('rows'));

        $this->assertTrue($rows['OK']['in_feed']);
        $this->assertSame([], $rows['OK']['reasons']);
        $this->assertSame([], $rows['OK']['warnings']);
        $this->assertTrue($rows['NOGTIN']['in_feed']);
        $this->assertSame(['no_gtin'], $rows['NOGTIN']['warnings']);
        $this->assertSame(['no_price'], $rows['NOPRICE']['reasons']);
        $this->assertSame(['wrong_currency'], $rows['USD']['reasons']);
        $this->assertSame(['sku_too_long'], $rows[str_repeat('L', 51)]['reasons']);
        $this->assertSame(['not_selected'], $rows['REMOVED']['reasons']);
        $this->assertFalse($rows['REMOVED']['in_feed']);
    }

    public function test_the_summary_counts_products_the_feed_cannot_serve(): void
    {
        $this->product($this->tenantId, 'OK', 1000, barcode: '5901234123457');
        $this->product($this->tenantId, 'NOGTIN', 1000);
        $this->product($this->tenantId, 'NOPRICE', null);

        $this->actingAs($this->owner)->getJson(route('channels.feeds.products', $this->profileId))
            ->assertOk()
            ->assertJsonPath('summary.in_feed', 2)
            ->assertJsonPath('summary.left_out', 1)
            ->assertJsonPath('summary.problems', 1)
            ->assertJsonPath('summary.warnings', 1);
        $this->assertSame(['NOGTIN', 'OK'], $this->served());
    }

    public function test_the_problems_filter_lists_only_selected_products_that_need_attention(): void
    {
        $this->product($this->tenantId, 'OK', 1000, barcode: '5901234123457');
        $this->product($this->tenantId, 'NOGTIN', 1000);
        $this->product($this->tenantId, 'NOPRICE', null);
        $removed = $this->product($this->tenantId, 'REMOVED', null);
        $this->actingAs($this->owner)->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'remove', 'product_ids' => [$removed]])->assertOk();

        $response = $this->actingAs($this->owner)->getJson(route('channels.feeds.products', ['profile' => $this->profileId, 'problems' => 1]))->assertOk();

        $this->assertSame(['NOGTIN', 'NOPRICE'], array_keys($this->bySku($response->json('rows'))));
        $response->assertJsonPath('filters.problems', true)->assertJsonPath('next_cursor', null);
    }

    public function test_an_out_of_stock_product_is_explained_on_a_stock_only_feed(): void
    {
        $profile = FeedProfile::query()->findOrFail($this->profileId);
        $profile->forceFill(['only_in_stock' => true])->save();
        $stocked = $this->product($this->tenantId, 'STOCKED', 1000, barcode: '5901234123457');
        $this->stockOf($this->tenantId, $stocked, '3');
        $this->product($this->tenantId, 'EMPTY', 1000, barcode: '5901234123458');

        $rows = $this->bySku($this->actingAs($this->owner)->getJson(route('channels.feeds.products', $this->profileId))->assertOk()->json('rows'));

        $this->assertTrue($rows['STOCKED']['in_feed']);
        $this->assertSame(['out_of_stock'], $rows['EMPTY']['reasons']);
    }

    public function test_the_problems_filter_pages_by_cursor(): void
    {
        for ($i = 1; $i <= 52; $i++) {
            $this->product($this->tenantId, sprintf('N-%02d', $i), null);
        }

        $first = $this->actingAs($this->owner)->getJson(route('channels.feeds.products', ['profile' => $this->profileId, 'problems' => 1]))->assertOk();
        $first->assertJsonCount(50, 'rows');

        $this->actingAs($this->owner)->getJson(route('channels.feeds.products', ['profile' => $this->profileId, 'problems' => 1, 'after' => $first->json('next_cursor')]))
            ->assertOk()
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('next_cursor', null);
    }

    public function test_the_inertia_page_gets_the_listing(): void
    {
        $this->product($this->tenantId, 'A', 1000);

        $this->actingAs($this->owner)->get(route('channels.feeds.products', $this->profileId))
            ->assertInertia(fn (Assert $page) => $page
                ->component('channels/feeds/Products')
                ->where('profile.id', $this->profileId)
                ->where('summary.total', 1)
                ->where('can_manage', true));
    }

    public function test_batch_and_selection_limits(): void
    {
        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'remove', 'product_ids' => []])
            ->assertUnprocessable();
        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'remove', 'product_ids' => range(1, 501)])
            ->assertUnprocessable();
        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'bogus', 'product_ids' => [1]])
            ->assertUnprocessable();
    }

    public function test_foreign_product_ids_are_ignored(): void
    {
        [$otherTenant] = $this->tenantWithMember();
        $foreign = $this->product($otherTenant, 'FOREIGN', 1000);

        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'remove', 'product_ids' => [$foreign]])
            ->assertOk()
            ->assertJsonPath('changed', 0);
        $this->assertSame(0, FeedSelection::query()->withoutGlobalScopes()->count());
    }

    public function test_a_manager_can_view_but_not_change_and_a_cashier_cannot_view(): void
    {
        $a = $this->product($this->tenantId, 'A', 1000);
        $manager = $this->addMember($this->tenantId, SystemRole::Manager);

        $this->actingAs($manager)->getJson(route('channels.feeds.products', $this->profileId))->assertOk()->assertJsonPath('can_manage', false);
        $this->actingAs($manager)->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'remove', 'product_ids' => [$a]])->assertForbidden();
        $this->actingAs($manager)->postJson(route('channels.feeds.selection.filter', $this->profileId), ['action' => 'remove'])->assertForbidden();
        $this->actingAs($manager)->postJson(route('channels.feeds.scope', $this->profileId), ['scope' => 'selected'])->assertForbidden();

        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->getJson(route('channels.feeds.products', $this->profileId))->assertForbidden();

        $this->assertSame(0, FeedSelection::query()->count());
        $this->assertSame(FeedProfile::SCOPE_ALL, FeedProfile::query()->find($this->profileId)->scope);
    }

    public function test_another_tenant_cannot_reach_the_profile(): void
    {
        $a = $this->product($this->tenantId, 'A', 1000);
        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $otherTenant, 'key' => 'feeds-selection-'.$otherTenant]]);

        $this->actingAs($otherOwner)->getJson(route('channels.feeds.products', $this->profileId))->assertNotFound();
        $this->actingAs($otherOwner)->postJson(route('channels.feeds.selection', $this->profileId), ['action' => 'remove', 'product_ids' => [$a]])->assertNotFound();
        $this->actingAs($otherOwner)->postJson(route('channels.feeds.selection.filter', $this->profileId), ['action' => 'remove'])->assertNotFound();
        $this->actingAs($otherOwner)->postJson(route('channels.feeds.scope', $this->profileId), ['scope' => 'selected'])->assertNotFound();

        $this->assertSame(0, FeedSelection::query()->withoutGlobalScopes()->count());
        $this->assertSame(FeedProfile::SCOPE_ALL, FeedProfile::query()->withoutGlobalScopes()->find($this->profileId)->scope);
    }

    public function test_a_disabled_flag_hides_the_endpoints(): void
    {
        $this->disableFeature('channels.feeds');

        $this->actingAs($this->owner)->getJson(route('channels.feeds.products', $this->profileId))->assertNotFound();
        $this->actingAs($this->owner)->postJson(route('channels.feeds.scope', $this->profileId), ['scope' => 'selected'])->assertNotFound();
    }

    public function test_a_profile_can_be_created_with_the_selected_scope(): void
    {
        $this->actingAs($this->owner)
            ->postJson(route('channels.feeds.store'), [
                'name' => 'Curated',
                'locale' => 'hu',
                'currency_code' => 'HUF',
                'link_template' => 'https://shop.example.com/p/{sku}',
                'image_template' => 'https://cdn.example.com/i/{sku}.jpg',
                'scope' => 'selected',
            ])
            ->assertCreated();

        $this->assertSame(FeedProfile::SCOPE_SELECTED, FeedProfile::query()->where('name', 'Curated')->value('scope'));
    }
}

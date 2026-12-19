<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use App\Models\User;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\ProductChannelStatusSource;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Models\PublishSelection;
use FountainTrade\Channels\Tests\Concerns\InteractsWithCatalogProducts;
use FountainTrade\Channels\Tests\Concerns\InteractsWithChannelsTenants;
use FountainTrade\Channels\Tests\Concerns\InteractsWithConnections;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

final class ChannelProductsTest extends TestCase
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

        $this->connectionId = $this->connectionIn(ConnectionStatus::Active, 'Main shop')->id;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rowsBySku(string $query = ''): array
    {
        $rows = [];

        foreach ($this->actingAs($this->owner)->getJson('/app/channels/products'.$query)->assertOk()->json('rows') as $row) {
            $rows[$row['sku']] = $row;
        }

        return $rows;
    }

    private function link(int $productId, LinkStatus $status, ?string $warning = null): void
    {
        ProductLink::query()->create([
            'connection_id' => $this->connectionId,
            'product_id' => $productId,
            'external_id' => 'ext-'.$productId,
            'external_sku' => 'SKU',
            'status' => $status,
            'matched_by' => 'sku',
            'warning' => $warning,
        ]);
    }

    public function test_every_product_shows_where_it_is_listed_and_why_it_is_not(): void
    {
        $linked = $this->catalogProduct($this->tenantId, 'LINKED');
        $conflict = $this->catalogProduct($this->tenantId, 'CONFLICT');
        $excluded = $this->catalogProduct($this->tenantId, 'EXCLUDED');
        $publishing = $this->catalogProduct($this->tenantId, 'PUBLISHING');
        $waiting = $this->catalogProduct($this->tenantId, 'WAITING');
        $this->catalogProduct($this->tenantId, 'PLAIN');
        $this->link($linked, LinkStatus::Linked);
        $this->link($conflict, LinkStatus::Conflict);
        $this->link($excluded, LinkStatus::Excluded);
        $this->link($publishing, LinkStatus::Publishing);
        PublishSelection::query()->create(['connection_id' => $this->connectionId, 'product_id' => $waiting, 'mode' => PublishSelection::INCLUDE]);

        $rows = $this->rowsBySku();

        $this->assertSame('in', $rows['LINKED']['channels'][0]['state']);
        $this->assertSame('problem', $rows['CONFLICT']['channels'][0]['state']);
        $this->assertSame(['conflict'], $rows['CONFLICT']['channels'][0]['reasons']);
        $this->assertTrue($rows['CONFLICT']['needs_attention']);
        $this->assertSame('out', $rows['EXCLUDED']['channels'][0]['state']);
        $this->assertSame(['excluded'], $rows['EXCLUDED']['channels'][0]['reasons']);
        $this->assertSame('pending', $rows['PUBLISHING']['channels'][0]['state']);
        $this->assertSame('pending', $rows['WAITING']['channels'][0]['state']);
        $this->assertSame(['waiting_for_publish'], $rows['WAITING']['channels'][0]['reasons']);
        $this->assertSame('out', $rows['PLAIN']['channels'][0]['state']);
        $this->assertSame(['not_selected'], $rows['PLAIN']['channels'][0]['reasons']);
        $this->assertSame('Main shop', $rows['PLAIN']['channels'][0]['name']);
        $this->assertStringEndsWith('/app/channels/connections/'.$this->connectionId.'/publish/rules', $rows['PLAIN']['channels'][0]['manage_url']);
        $this->assertFalse($rows['LINKED']['needs_attention']);
    }

    public function test_the_problems_filter_lists_only_products_that_need_attention(): void
    {
        $this->link($this->catalogProduct($this->tenantId, 'OK'), LinkStatus::Linked);
        $this->link($this->catalogProduct($this->tenantId, 'BROKEN'), LinkStatus::Broken);
        $this->catalogProduct($this->tenantId, 'PLAIN');

        $response = $this->actingAs($this->owner)->getJson('/app/channels/products?problems=1')->assertOk();

        $this->assertSame(['BROKEN'], array_column($response->json('rows'), 'sku'));
        $response->assertJsonPath('filters.problems', true)->assertJsonPath('next_cursor', null);
    }

    public function test_the_search_term_narrows_the_list_and_paging_uses_a_cursor(): void
    {
        $this->catalogProduct($this->tenantId, 'ALPHA-1');
        $this->catalogProduct($this->tenantId, 'BETA-1');

        $this->assertSame(['ALPHA-1'], array_keys($this->rowsBySku('?term=ALPHA')));

        for ($i = 0; $i < 52; $i++) {
            $this->catalogProduct($this->tenantId, 'BULK-'.$i);
        }

        $first = $this->actingAs($this->owner)->getJson('/app/channels/products')->assertOk();
        $this->assertCount(50, $first->json('rows'));
        $this->assertNotNull($first->json('next_cursor'));

        $second = $this->actingAs($this->owner)->getJson('/app/channels/products?after='.$first->json('next_cursor'))->assertOk();
        $this->assertCount(4, $second->json('rows'));
        $this->assertNull($second->json('next_cursor'));
    }

    public function test_a_failing_source_shows_an_unavailable_channel_and_keeps_the_other_results(): void
    {
        $this->catalogProduct($this->tenantId, 'A');
        $this->app->tag([ThrowingStatusSource::class], 'channels.product-status-sources');

        $channels = $this->rowsBySku()['A']['channels'];
        $states = array_column($channels, 'state');

        $this->assertContains('out', $states);
        $this->assertContains('unavailable', $states);
        $unavailable = $channels[array_search('unavailable', $states, true)];
        $this->assertSame(['source_unavailable'], $unavailable['reasons']);
        $this->assertStringNotContainsString('secret detail', (string) json_encode($channels));
    }

    public function test_a_connection_that_is_not_live_is_not_listed(): void
    {
        $this->catalogProduct($this->tenantId, 'A');
        $this->connectionIn(ConnectionStatus::Revoked, 'Old shop');

        $names = array_column($this->rowsBySku()['A']['channels'], 'name');

        $this->assertSame(['Main shop'], $names);
    }

    public function test_a_cashier_cannot_view_and_another_tenant_sees_only_its_own_products(): void
    {
        $this->catalogProduct($this->tenantId, 'MINE');
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);
        $this->actingAs($cashier)->getJson('/app/channels/products')->assertForbidden();

        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherOwner);

        $response = $this->actingAs($otherOwner)->getJson('/app/channels/products')->assertOk();
        $this->assertSame([], $response->json('rows'));
    }

    public function test_the_page_is_hidden_when_the_channels_feature_is_off(): void
    {
        $this->disableFeature('channels.connections');

        $this->actingAs($this->owner)->getJson('/app/channels/products')->assertNotFound();
    }
}

final class ThrowingStatusSource implements ProductChannelStatusSource
{
    public function statusesFor(array $products): array
    {
        throw new RuntimeException('secret detail');
    }
}

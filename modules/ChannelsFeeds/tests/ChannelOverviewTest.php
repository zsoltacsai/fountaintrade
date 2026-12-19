<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use App\Models\User;
use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ChannelOverviewTest extends TestCase
{
    use FeedsFixtures;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('channels.connections');
        $this->enableFeature('channels.feeds');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($this->owner);
    }

    private function feed(string $name, string $scope = 'all'): int
    {
        return $this->app->make(FeedProfiles::class)->create($name, 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg', scope: $scope)->id;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rowsBySku(): array
    {
        $rows = [];

        foreach ($this->actingAs($this->owner)->getJson('/app/channels/products')->assertOk()->json('rows') as $row) {
            $rows[$row['sku']] = $row;
        }

        return $rows;
    }

    public function test_the_overview_shows_each_feed_with_its_state_and_reason(): void
    {
        $this->product($this->tenantId, 'GOOD', 1000, barcode: '5901234123457');
        $this->product($this->tenantId, 'NOPRICE', null);
        $google = $this->feed('Google');
        $selected = $this->feed('Only chosen', 'selected');

        $rows = $this->rowsBySku();
        $good = array_column($rows['GOOD']['channels'], null, 'name');
        $noPrice = array_column($rows['NOPRICE']['channels'], null, 'name');

        $this->assertSame('in', $good['Google']['state']);
        $this->assertSame('feed', $good['Google']['kind']);
        $this->assertSame('out', $good['Only chosen']['state']);
        $this->assertSame(['not_selected'], $good['Only chosen']['reasons']);
        $this->assertSame('problem', $noPrice['Google']['state']);
        $this->assertSame(['no_price'], $noPrice['Google']['reasons']);
        $this->assertTrue($rows['NOPRICE']['needs_attention']);
        $this->assertStringEndsWith('/app/channels/feeds/'.$google.'/products', $good['Google']['manage_url']);
        $this->assertStringEndsWith('/app/channels/feeds/'.$selected.'/products', $good['Only chosen']['manage_url']);
    }

    public function test_a_disabled_feed_counts_as_not_listed(): void
    {
        $this->product($this->tenantId, 'GOOD', 1000, barcode: '5901234123457');
        $id = $this->feed('Google');
        $this->app->make(FeedProfiles::class)->setEnabled($id, false);

        $status = $this->rowsBySku()['GOOD']['channels'][0];

        $this->assertSame('out', $status['state']);
        $this->assertSame(['feed_disabled'], $status['reasons']);
    }

    public function test_the_problems_filter_works_across_feeds(): void
    {
        $this->product($this->tenantId, 'GOOD', 1000, barcode: '5901234123457');
        $this->product($this->tenantId, 'NOPRICE', null);
        $this->feed('Google');

        $response = $this->actingAs($this->owner)->getJson('/app/channels/products?problems=1')->assertOk();

        $this->assertSame(['NOPRICE'], array_column($response->json('rows'), 'sku'));
    }

    public function test_feeds_are_not_listed_when_the_feeds_flag_is_off_or_for_another_tenant(): void
    {
        $this->product($this->tenantId, 'GOOD', 1000, barcode: '5901234123457');
        $this->feed('Google');
        $this->disableFeature('channels.feeds');

        $this->assertSame([], $this->rowsBySku()['GOOD']['channels']);

        $this->enableFeature('channels.feeds');
        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->product($otherTenant, 'THEIRS', 1000, barcode: '5901234123458');

        $rows = [];

        foreach ($this->actingAs($otherOwner)->getJson('/app/channels/products')->assertOk()->json('rows') as $row) {
            $rows[$row['sku']] = $row;
        }

        $this->assertSame(['THEIRS'], array_keys($rows));
        $this->assertSame([], $rows['THEIRS']['channels']);
    }
}

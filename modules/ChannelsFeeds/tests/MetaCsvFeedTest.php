<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use App\Models\User;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MetaCsvFeedTest extends TestCase
{
    use FeedsFixtures;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('channels.feeds');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $this->tenantId, 'key' => 'feeds-selection-'.$this->tenantId]]);
        $this->actingAs($this->owner);
    }

    private function metaFeed(?string $brand = 'Acme'): string
    {
        return $this->app->make(FeedProfiles::class)->create(
            'Meta feed',
            'hu',
            'HUF',
            'https://shop.example.com/p/{sku}',
            'https://cdn.example.com/i/{sku}.jpg',
            format: FeedProfiles::FORMAT_META_CSV,
            defaultBrand: $brand,
        )->url;
    }

    /**
     * @return list<list<string|null>>
     */
    private function rows(string $url): array
    {
        $response = $this->get($url);
        $response->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            $this->fail('The temporary stream could not be opened.');
        }

        fwrite($stream, substr($content, 3));
        rewind($stream);
        $rows = [];

        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }

    public function test_a_meta_profile_has_a_csv_address_and_serves_the_meta_columns(): void
    {
        $url = $this->metaFeed();
        $this->assertMatchesRegularExpression('#/feeds/channels/[a-f0-9]{48}\.csv$#', $url);
        $id = $this->product($this->tenantId, 'SKU-1', 127000, barcode: '5901234123457', name: 'Chair, "oak"', description: 'Solid');
        $this->stockOf($this->tenantId, $id, '4');
        $this->product($this->tenantId, 'SKU-2', 5000);

        $rows = $this->rows($url);

        $this->assertSame(['id', 'title', 'description', 'availability', 'condition', 'price', 'link', 'image_link', 'brand', 'gtin', 'sale_price', 'sale_price_effective_date'], $rows[0]);
        $this->assertCount(3, $rows);
        $byId = [];

        foreach (array_slice($rows, 1) as $row) {
            $byId[(string) $row[0]] = $row;
        }

        $this->assertSame('Chair, "oak"', $byId['SKU-1'][1]);
        $this->assertSame('in stock', $byId['SKU-1'][3]);
        $this->assertSame('new', $byId['SKU-1'][4]);
        $this->assertSame(Money::ofMinor(127000, 'HUF')->majorAmount().' HUF', $byId['SKU-1'][5]);
        $this->assertSame('https://shop.example.com/p/SKU-1', $byId['SKU-1'][6]);
        $this->assertSame('Acme', $byId['SKU-1'][8]);
        $this->assertSame('5901234123457', $byId['SKU-1'][9]);
        $this->assertSame('out of stock', $byId['SKU-2'][3]);
        $this->assertSame('', $byId['SKU-2'][9]);
    }

    public function test_the_address_works_only_with_the_extension_of_its_format(): void
    {
        $csv = $this->metaFeed();
        $xml = $this->app->make(FeedProfiles::class)->create('Google feed', 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg')->url;

        $this->get(substr($csv, 0, -4).'.xml')->assertNotFound();
        $this->get(substr($xml, 0, -4).'.csv')->assertNotFound();
        $this->get($xml)->assertOk();
    }

    public function test_without_a_brand_only_products_with_a_barcode_are_served(): void
    {
        $url = $this->metaFeed(null);
        $this->product($this->tenantId, 'WITH', 1000, barcode: '5901234123457');
        $this->product($this->tenantId, 'WITHOUT', 1000);

        $this->assertSame(['WITH'], array_column(array_slice($this->rows($url), 1), 0));
    }

    public function test_the_product_list_explains_the_missing_brand_or_barcode(): void
    {
        $this->metaFeed(null);
        $profileId = (int) FeedProfile::query()->value('id');
        $this->product($this->tenantId, 'WITHOUT', 1000);

        $rows = $this->actingAs($this->owner)->getJson(route('channels.feeds.products', $profileId))->assertOk()->json('rows');

        $this->assertSame(['meta_needs_brand_or_gtin'], $rows[0]['reasons']);
        $this->assertFalse($rows[0]['in_feed']);
    }

    public function test_other_tenants_products_never_reach_the_csv(): void
    {
        $url = $this->metaFeed();
        [$other] = $this->tenantWithMember();
        $this->product($other, 'FOREIGN', 1000);
        $this->product($this->tenantId, 'MINE', 1000);

        $this->assertSame(['MINE'], array_column(array_slice($this->rows($url), 1), 0));
    }

    public function test_the_format_and_the_brand_are_validated_on_creation(): void
    {
        $payload = [
            'name' => 'Meta',
            'locale' => 'hu',
            'currency_code' => 'HUF',
            'link_template' => 'https://shop.example.com/p/{sku}',
            'image_template' => 'https://cdn.example.com/i/{sku}.jpg',
        ];

        $this->actingAs($this->owner)->postJson(route('channels.feeds.store'), $payload + ['format' => 'nonsense'])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'invalid_format');
        $this->actingAs($this->owner)->postJson(route('channels.feeds.store'), $payload + ['format' => 'meta_csv', 'default_brand' => str_repeat('b', 101)])
            ->assertUnprocessable();

        $created = $this->actingAs($this->owner)->postJson(route('channels.feeds.store'), $payload + ['format' => 'meta_csv', 'default_brand' => 'Acme'])->assertCreated();
        $this->assertStringEndsWith('.csv', (string) $created->json('url'));
        $this->assertSame('Acme', FeedProfile::query()->value('default_brand'));

        $this->actingAs($this->owner)->getJson(route('channels.feeds.index'))
            ->assertJsonPath('profiles.0.format', 'meta_csv')
            ->assertJsonPath('profiles.0.default_brand', 'Acme');
    }

    public function test_a_rotated_meta_address_keeps_the_csv_extension(): void
    {
        $this->metaFeed();
        $id = (int) FeedProfile::query()->value('id');

        $url = (string) $this->actingAs($this->owner)->postJson(route('channels.feeds.rotate', $id))->assertOk()->json('url');

        $this->assertStringEndsWith('.csv', $url);
        $this->get($url)->assertOk();
    }
}

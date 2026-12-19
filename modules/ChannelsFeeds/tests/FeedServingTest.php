<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;
use Tests\TestCase;

final class FeedServingTest extends TestCase
{
    use FeedsFixtures;
    use RefreshDatabase;

    private int $tenantId;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('channels.feeds');
        [$this->tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->actingAs($owner);
        $this->url = $this->makeFeed('Main feed');
    }

    private function makeFeed(string $name, string $locale = 'hu', string $currency = 'HUF', bool $onlyInStock = false): string
    {
        return $this->app->make(FeedProfiles::class)->create($name, $locale, $currency, 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg', $onlyInStock)->url;
    }

    private function feed(?string $url = null): SimpleXMLElement
    {
        $response = $this->get($url ?? $this->url);
        $response->assertOk();

        return new SimpleXMLElement($response->streamedContent());
    }

    /**
     * @return list<string>
     */
    private function ids(SimpleXMLElement $xml): array
    {
        $ids = [];

        foreach ($xml->channel->item as $item) {
            $ids[] = (string) $item->children('g', true)->id;
        }

        sort($ids);

        return $ids;
    }

    public function test_the_feed_is_a_valid_rss_document_with_the_merchant_namespace(): void
    {
        $id = $this->product($this->tenantId, 'SKU-1', 127000, barcode: '5901234123457', name: 'Chair & Table', description: '<p>Solid   oak</p>');
        $this->stockOf($this->tenantId, $id, '4');

        $response = $this->get($this->url);
        $response->assertOk();
        $this->assertStringStartsWith('application/xml', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        $xml = new SimpleXMLElement($response->streamedContent());
        $this->assertSame('2.0', (string) $xml['version']);
        $this->assertSame('Main feed', (string) $xml->channel->title);
        $this->assertSame('hu', (string) $xml->channel->language);
        $this->assertCount(1, $xml->channel->item);

        $item = $xml->channel->item[0];
        $google = $item->children('http://base.google.com/ns/1.0');

        $this->assertSame('SKU-1', (string) $google->id);
        $this->assertSame('Chair & Table', (string) $item->title);
        $this->assertSame('Solid oak', (string) $item->description);
        $this->assertSame('https://shop.example.com/p/SKU-1', (string) $item->link);
        $this->assertSame('https://cdn.example.com/i/SKU-1.jpg', (string) $google->image_link);
        $this->assertSame('in_stock', (string) $google->availability);
        $this->assertSame('new', (string) $google->condition);
        $this->assertSame(Money::ofMinor(127000, 'HUF')->majorAmount().' HUF', (string) $google->price);
        $this->assertSame('5901234123457', (string) $google->gtin);
    }

    public function test_a_product_without_a_barcode_declares_that_no_identifier_exists(): void
    {
        $this->product($this->tenantId, 'SKU-2', 1000);

        $google = $this->feed()->channel->item[0]->children('http://base.google.com/ns/1.0');

        $this->assertSame('no', (string) $google->identifier_exists);
        $this->assertCount(0, $google->gtin);
    }

    public function test_availability_follows_the_stock_and_the_profile_can_hide_empty_products(): void
    {
        $stocked = $this->product($this->tenantId, 'IN', 1000);
        $this->stockOf($this->tenantId, $stocked, '2.5');
        $this->product($this->tenantId, 'OUT', 1000);

        $all = $this->feed();
        $availability = [];

        foreach ($all->channel->item as $item) {
            $google = $item->children('http://base.google.com/ns/1.0');
            $availability[(string) $google->id] = (string) $google->availability;
        }

        $this->assertSame(['IN' => 'in_stock', 'OUT' => 'out_of_stock'], $availability);
        $this->assertSame(['IN'], $this->ids($this->feed($this->makeFeed('Stocked only', onlyInStock: true))));
    }

    public function test_unsellable_products_are_left_out(): void
    {
        $this->product($this->tenantId, 'OK', 1000);
        $this->product($this->tenantId, 'NOPRICE', null);
        $this->product($this->tenantId, 'ZERO', 0);
        $this->product($this->tenantId, 'EUR', 1000, 'EUR');
        $this->product($this->tenantId, 'INACTIVE', 1000, active: false);
        $this->product($this->tenantId, str_repeat('L', 51), 1000);

        $this->assertSame(['OK'], $this->ids($this->feed()));
    }

    public function test_a_second_tenants_products_never_appear_in_the_feed(): void
    {
        $this->product($this->tenantId, 'MINE', 1000);
        [$otherTenant] = $this->tenantWithMember();
        $this->product($otherTenant, 'THEIRS', 1000);

        $this->assertSame(['MINE'], $this->ids($this->feed()));

        $this->actAsTenant($otherTenant);
        $this->assertSame(['MINE'], $this->ids($this->feed()));
    }

    public function test_a_feed_url_serves_only_its_own_tenant_even_for_a_foreign_session(): void
    {
        $this->product($this->tenantId, 'MINE', 1000);
        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->product($otherTenant, 'THEIRS', 1000);
        $this->actAsTenant($otherTenant);
        $this->actingAs($otherOwner);
        $otherUrl = $this->makeFeed('Other feed');

        $this->assertSame(['THEIRS'], $this->ids($this->feed($otherUrl)));
        $this->assertSame(['MINE'], $this->ids($this->feed($this->url)));
    }

    public function test_every_failure_looks_the_same_as_an_unknown_token(): void
    {
        $unknown = $this->get('/feeds/channels/'.str_repeat('a', 48).'.xml');
        $unknown->assertNotFound();
        $bodies = [(string) $unknown->getContent()];

        $bodies[] = (string) $this->get('/feeds/channels/short.xml')->assertNotFound()->getContent();
        $bodies[] = (string) $this->get('/feeds/channels/'.strtoupper(str_repeat('a', 48)).'.xml')->assertNotFound()->getContent();

        $this->disableFeature('channels.feeds');
        $bodies[] = (string) $this->get($this->url)->assertNotFound()->getContent();
        $this->enableFeature('channels.feeds');

        $this->assertSame(1, DB::table('channels_feed_profiles')->count());
        DB::table('channels_feed_profiles')->update(['enabled' => false]);
        $bodies[] = (string) $this->get($this->url)->assertNotFound()->getContent();
        DB::table('channels_feed_profiles')->update(['enabled' => true]);

        foreach ($bodies as $body) {
            $this->assertSame($bodies[0], $body);
        }
    }

    public function test_a_tenant_without_the_channels_module_gets_a_404(): void
    {
        $this->product($this->tenantId, 'MINE', 1000);
        [$bareTenant, $bareOwner] = $this->tenantWithMember(plan: PlanSlug::Start);
        $this->actAsTenant($bareTenant);
        $this->actingAs($bareOwner);
        $this->enableFeature('channels.feeds');

        DB::table('channels_feed_profiles')->insert([
            'tenant_id' => $bareTenant, 'name' => 'Bare', 'format' => 'google_merchant', 'locale' => 'hu', 'currency_code' => 'HUF',
            'link_template' => 'https://a.example/{sku}', 'image_template' => 'https://a.example/i.jpg', 'only_in_stock' => false, 'enabled' => true,
            'token_hash' => hash('sha256', str_repeat('b', 48)), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/feeds/channels/'.str_repeat('b', 48).'.xml')->assertNotFound();
    }

    public function test_the_channel_title_is_cleaned_of_invalid_xml_characters(): void
    {
        $this->product($this->tenantId, 'SKU-1', 1000);
        DB::table('channels_feed_profiles')->update(['name' => "Main\u{0001}  <b>feed</b>\u{FFFF}"]);

        $xml = $this->feed();

        $this->assertSame('Main feed', (string) $xml->channel->title);
        $this->assertCount(1, $xml->channel->item);
    }

    public function test_a_channel_title_that_is_empty_after_cleaning_falls_back_to_a_default(): void
    {
        DB::table('channels_feed_profiles')->update(['name' => "\u{0001}\u{0002}"]);

        $this->assertSame('Feed', (string) $this->feed()->channel->title);
    }

    public function test_the_english_profile_labels_the_channel_in_english(): void
    {
        $xml = $this->feed($this->makeFeed('English feed', 'en', 'EUR'));

        $this->assertSame('Product feed', (string) $xml->channel->description);
        $this->assertSame('en', (string) $xml->channel->language);
    }

    public function test_the_feed_is_throttled_per_token(): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->get($this->url)->assertOk();
        }

        $this->get($this->url)->assertStatus(429);
    }
}

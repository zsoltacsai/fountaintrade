<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use App\Models\User;
use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;
use Tests\TestCase;

final class BrandFeedTest extends TestCase
{
    use FeedsFixtures;
    use RefreshDatabase;

    private int $tenantId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
        $this->enableFeature('channels.feeds');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $this->tenantId, 'key' => 'feeds-brand-'.$this->tenantId]]);
        $this->actingAs($this->owner);
    }

    private function url(string $format, ?string $defaultBrand = null): string
    {
        return $this->app->make(FeedProfiles::class)->create('Feed '.$format, 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg', format: $format, defaultBrand: $defaultBrand)->url;
    }

    public function test_the_google_feed_carries_the_product_brand_and_falls_back_to_the_default(): void
    {
        $withBrand = $this->product($this->tenantId, 'BRANDED', 1000, barcode: '5901234123457');
        $this->product($this->tenantId, 'PLAIN', 1000, barcode: '5901234123458');
        $this->brandFor($this->tenantId, $withBrand, 'Acme & Co');

        $xml = new SimpleXMLElement($this->get($this->url(FeedProfiles::FORMAT_GOOGLE_MERCHANT, 'House'))->assertOk()->streamedContent());
        $brands = [];

        foreach ($xml->channel->item as $item) {
            $brands[(string) $item->children('g', true)->id] = (string) $item->children('g', true)->brand;
        }

        $this->assertSame(['BRANDED' => 'Acme & Co', 'PLAIN' => 'House'], $brands);
    }

    public function test_the_google_feed_has_no_brand_element_without_any_brand(): void
    {
        $this->product($this->tenantId, 'PLAIN', 1000, barcode: '5901234123458');

        $xml = new SimpleXMLElement($this->get($this->url(FeedProfiles::FORMAT_GOOGLE_MERCHANT))->assertOk()->streamedContent());

        $this->assertCount(0, $xml->channel->item[0]->children('g', true)->brand);
    }

    public function test_a_product_brand_satisfies_the_meta_rule_and_fills_its_row(): void
    {
        $id = $this->product($this->tenantId, 'BRANDED', 1000);
        $this->brandFor($this->tenantId, $id, 'Acme');
        $this->product($this->tenantId, 'NOTHING', 1000);

        $content = $this->get($this->url(FeedProfiles::FORMAT_META_CSV))->assertOk()->streamedContent();

        $this->assertStringContainsString('"BRANDED"', $content);
        $this->assertStringContainsString('"Acme"', $content);
        $this->assertStringNotContainsString('"NOTHING"', $content);
    }

    public function test_an_archived_or_blank_brand_does_not_satisfy_the_meta_rule(): void
    {
        $archived = $this->product($this->tenantId, 'ARCHIVED', 1000);
        $this->brandFor($this->tenantId, $archived, 'Old');
        DB::table('catalog_brands')->where('name', 'Old')->update(['deleted_at' => now()]);
        $blank = $this->product($this->tenantId, 'BLANK', 1000);
        $this->brandFor($this->tenantId, $blank, ' <b></b> ');
        $this->product($this->tenantId, 'GOOD', 1000, barcode: '5901234123457');

        $content = $this->get($this->url(FeedProfiles::FORMAT_META_CSV))->assertOk()->streamedContent();

        $this->assertStringContainsString('"GOOD"', $content);
        $this->assertStringNotContainsString('"ARCHIVED"', $content);
        $this->assertStringNotContainsString('"BLANK"', $content);
    }

    public function test_the_pepita_feed_writes_the_brand_after_the_description(): void
    {
        $id = $this->product($this->tenantId, 'BRANDED', 1270, barcode: '5901234123457', description: 'Solid');
        $categoryId = (int) DB::table('catalog_categories')->insertGetId(['tenant_id' => $this->tenantId, 'name' => 'Chairs', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('catalog_products')->where('id', $id)->update(['category_id' => $categoryId, 'vat_rate_code' => 'standard']);
        $this->brandFor($this->tenantId, $id, 'Acme');

        $xml = new SimpleXMLElement($this->get($this->url(FeedProfiles::FORMAT_PEPITA_XML))->assertOk()->streamedContent());
        $descriptions = $xml->children('https://pepita.hu/feed/1.0')->Product->children('https://pepita.hu/feed/1.0')->Descriptions->children('https://pepita.hu/feed/1.0');
        $names = [];

        foreach ($descriptions as $child) {
            $names[] = $child->getName();
        }

        $this->assertSame(['Name', 'Description', 'Brand'], $names);
        $this->assertSame('Acme', (string) $descriptions->Brand);
    }
}

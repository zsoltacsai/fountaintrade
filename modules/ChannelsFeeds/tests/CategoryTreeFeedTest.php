<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use App\Models\User;
use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;
use Tests\TestCase;

final class CategoryTreeFeedTest extends TestCase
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
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $this->tenantId, 'key' => 'feeds-tree-'.$this->tenantId]]);
        $this->actingAs($this->owner);

        $home = $this->category('Home', null);
        $furniture = $this->category('Furniture', $home);
        $chairs = $this->category('Chairs', $furniture);
        $productId = $this->product($this->tenantId, 'SKU-1', 1270, barcode: '5901234123457', description: 'Solid');
        DB::table('catalog_products')->where('id', $productId)->update(['category_id' => $chairs, 'vat_rate_code' => 'standard']);
    }

    private function category(string $name, ?int $parent): int
    {
        return (int) DB::table('catalog_categories')->insertGetId(['tenant_id' => $this->tenantId, 'name' => $name, 'parent_category_id' => $parent, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function feedContent(string $format): string
    {
        $url = $this->app->make(FeedProfiles::class)->create('Feed '.$format, 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg', format: $format)->url;

        return $this->get($url)->assertOk()->streamedContent();
    }

    public function test_the_google_feed_carries_the_full_path_as_product_type(): void
    {
        $xml = new SimpleXMLElement($this->feedContent(FeedProfiles::FORMAT_GOOGLE_MERCHANT));

        $this->assertSame('Home > Furniture > Chairs', (string) $xml->channel->item[0]->children('g', true)->product_type);
    }

    public function test_the_pepita_feed_lists_the_path_from_the_root_to_the_leaf(): void
    {
        $xml = new SimpleXMLElement($this->feedContent(FeedProfiles::FORMAT_PEPITA_XML));
        $xml->registerXPathNamespace('p', 'https://pepita.hu/feed/1.0');
        $names = array_map('strval', $xml->xpath('//p:Categories/p:Category/p:Name') ?: []);

        $this->assertSame(['Home', 'Furniture', 'Chairs'], $names);
    }

    public function test_a_product_without_a_category_has_no_product_type(): void
    {
        DB::table('catalog_products')->update(['category_id' => null]);

        $this->assertStringNotContainsString('product_type', $this->feedContent(FeedProfiles::FORMAT_GOOGLE_MERCHANT));
    }
}

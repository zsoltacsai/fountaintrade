<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use App\Models\User;
use FountainTrade\ChannelsFeeds\InvalidFeedOperation;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\ChannelsFeeds\Services\FeedItemFactory;
use FountainTrade\ChannelsFeeds\Services\FeedProfileCreated;
use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use FountainTrade\ChannelsFeeds\Services\FeedText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use SimpleXMLElement;
use Tests\TestCase;

final class PepitaFeedTest extends TestCase
{
    use FeedsFixtures;
    use RefreshDatabase;

    private const string NAMESPACE = 'https://pepita.hu/feed/1.0';

    private int $tenantId;

    private User $owner;

    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
        $this->enableFeature('channels.feeds');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $this->tenantId, 'key' => 'feeds-pepita-'.$this->tenantId]]);
        $this->actingAs($this->owner);
        $this->categoryId = $this->category($this->tenantId, 'Chairs');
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

    private function pepitaProduct(string $sku, int $grossMinor = 1270, ?string $barcode = null, string $quantity = '4', ?string $description = 'Solid oak', bool $withCategory = true, ?string $vat = 'standard'): int
    {
        $id = $this->product($this->tenantId, $sku, $grossMinor, barcode: $barcode, name: 'Chair '.$sku, description: $description);

        DB::table('catalog_products')->where('id', $id)->update([
            'category_id' => $withCategory ? $this->categoryId : null,
            'vat_rate_code' => $vat,
        ]);

        if ($quantity !== '0') {
            $this->stockOf($this->tenantId, $id, $quantity);
        }

        return $id;
    }

    private function createFeed(?int $delay = null, string $name = 'Pepita'): FeedProfileCreated
    {
        return $this->app->make(FeedProfiles::class)->create(
            $name,
            'hu',
            'HUF',
            'https://shop.example.com/p/{sku}',
            'https://cdn.example.com/i/{sku}.jpg',
            format: FeedProfiles::FORMAT_PEPITA_XML,
            shippingDelayDays: $delay,
        );
    }

    /**
     * @return array<int|string, mixed>
     */
    private function shape(SimpleXMLElement|string $source): array
    {
        $xml = $source instanceof SimpleXMLElement ? $source : new SimpleXMLElement((string) file_get_contents($source));

        return $this->tree($xml->children(self::NAMESPACE)->Product[0]);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function tree(SimpleXMLElement $node): array
    {
        $shape = [];

        foreach ($node->children(self::NAMESPACE) as $child) {
            $entry = [$child->getName() => $this->tree($child)];

            if ($shape === [] || end($shape) !== $entry) {
                $shape[] = $entry;
            }
        }

        return $shape;
    }

    private function tokenOf(string $url): string
    {
        preg_match('#/feeds/channels/([a-f0-9]{48})#', $url, $matches);

        return $matches[1] ?? '';
    }

    private function xml(string $url): SimpleXMLElement
    {
        $response = $this->get($url);
        $response->assertOk();
        $this->assertStringStartsWith('application/xml', (string) $response->headers->get('Content-Type'));

        return new SimpleXMLElement($response->streamedContent());
    }

    /**
     * @return list<string>
     */
    private function ids(SimpleXMLElement $xml): array
    {
        $xml->registerXPathNamespace('p', self::NAMESPACE);
        $ids = [];

        foreach ($xml->xpath('/p:Catalog/p:Product/p:Id') ?: [] as $node) {
            $ids[] = (string) $node;
        }

        sort($ids);

        return $ids;
    }

    public function test_creating_a_pepita_profile_returns_a_full_and_a_stock_address(): void
    {
        $created = $this->createFeed();

        $this->assertMatchesRegularExpression('#/feeds/channels/[a-f0-9]{48}\.xml$#', $created->url);
        $this->assertMatchesRegularExpression('#/feeds/channels/[a-f0-9]{48}/stock\.xml$#', (string) $created->stockUrl);
        $this->assertStringContainsString($this->tokenOf($created->url), (string) $created->stockUrl);
    }

    public function test_the_full_feed_follows_the_pepita_structure(): void
    {
        $id = $this->pepitaProduct('SKU-1', barcode: '5901234123457');
        $created = $this->createFeed(3);
        $xml = $this->xml($created->url);

        $this->assertSame(self::NAMESPACE, $xml->getNamespaces()[''] ?? null);
        $product = $xml->children(self::NAMESPACE)->Product;
        $this->assertCount(1, $product);

        $names = [];

        foreach ($product->children(self::NAMESPACE) as $child) {
            $names[] = $child->getName();
        }

        $this->assertSame(['Id', 'LastMod', 'StructuredId', 'ProductNumber', 'Descriptions', 'Prices', 'Categories', 'Photos', 'ProductUrl', 'Availability'], $names);
        $this->assertSame('vd-'.$id, (string) $product->Id);
        $this->assertMatchesRegularExpression('/^\d+$/', (string) $product->LastMod);
        $this->assertSame('5901234123457', (string) $product->StructuredId);
        $this->assertSame('SKU-1', (string) $product->ProductNumber);
        $this->assertSame('Chair SKU-1', (string) $product->Descriptions->Name);
        $this->assertSame('Solid oak', (string) $product->Descriptions->Description);
        $this->assertSame('HUF', (string) $product->Prices->Currency);
        $this->assertSame('1270', (string) $product->Prices->Price);
        $this->assertSame('27', (string) $product->Prices->VatPercent);
        $this->assertSame((string) $this->categoryId, (string) $product->Categories->Category->Id);
        $this->assertSame('Chairs', (string) $product->Categories->Category->Name);
        $this->assertSame('https://cdn.example.com/i/SKU-1.jpg', (string) $product->Photos->Photo->Url);
        $this->assertSame('true', (string) $product->Photos->Photo->IsPrimary);
        $this->assertSame('https://shop.example.com/p/SKU-1', (string) $product->ProductUrl);
        $this->assertSame('true', (string) $product->Availability->Available);
        $this->assertSame('4', (string) $product->Availability->Quantity);
        $this->assertSame('3', (string) $product->Availability->ShippingDelay);
    }

    public function test_the_element_structure_matches_the_live_plugin_output(): void
    {
        $this->pepitaProduct('HDS10-001');
        $created = $this->createFeed(2);

        $this->assertSame($this->shape(__DIR__.'/fixtures/pepita-live-full-sample.xml'), $this->shape($this->xml($created->url)));
        $this->assertSame($this->shape(__DIR__.'/fixtures/pepita-live-stock-sample.xml'), $this->shape($this->xml((string) $created->stockUrl)));
    }

    public function test_the_stock_feed_lists_the_same_ids_with_availability_and_price_only(): void
    {
        $this->pepitaProduct('SKU-1');
        $this->pepitaProduct('SKU-2', 1050, quantity: '0');
        $created = $this->createFeed();

        $full = $this->xml($created->url);
        $stock = $this->xml((string) $created->stockUrl);

        $this->assertSame($this->ids($full), $this->ids($stock));
        $this->assertCount(2, $this->ids($stock));

        $names = [];

        foreach ($stock->children(self::NAMESPACE)->Product[0]->children(self::NAMESPACE) as $child) {
            $names[] = $child->getName();
        }

        $this->assertSame(['Id', 'Availability', 'Prices'], $names);

        $unavailable = null;

        foreach ($stock->children(self::NAMESPACE)->Product as $product) {
            if ((string) $product->Availability->Available === 'false') {
                $unavailable = $product;
            }
        }

        $this->assertNotNull($unavailable);
        $this->assertSame('0', (string) $unavailable->Availability->Quantity);
        $this->assertSame('1050', (string) $unavailable->Prices->Price);
    }

    public function test_products_missing_a_pepita_requirement_are_left_out_and_explained(): void
    {
        $this->pepitaProduct('OK-1');
        $this->pepitaProduct('NO-DESC', description: null);
        $this->pepitaProduct('NO-CAT', withCategory: false);
        $this->pepitaProduct('NO-VAT', vat: null);
        $created = $this->createFeed();

        $this->assertCount(1, $this->ids($this->xml($created->url)));

        $page = $this->getJson('/app/channels/feeds/'.$created->id.'/products?problems=1');
        $page->assertOk();
        $reasons = [];

        foreach ($page->json('rows') as $row) {
            $reasons[$row['sku']] = $row['reasons'];
        }

        $this->assertSame(['pepita_missing_description'], $reasons['NO-DESC']);
        $this->assertSame(['pepita_missing_category'], $reasons['NO-CAT']);
        $this->assertSame(['pepita_missing_vat'], $reasons['NO-VAT']);
    }

    public function test_a_product_whose_category_no_longer_exists_is_reported_and_left_out(): void
    {
        $this->pepitaProduct('OK-1');
        $orphan = $this->pepitaProduct('ORPHAN');
        $gone = $this->category($this->tenantId, 'Removed');
        DB::table('catalog_products')->where('id', $orphan)->update(['category_id' => $gone]);
        DB::table('catalog_categories')->where('id', $gone)->update(['deleted_at' => now()]);
        $created = $this->createFeed();

        $this->assertCount(1, $this->ids($this->xml($created->url)));

        $rows = [];

        foreach ($this->getJson('/app/channels/feeds/'.$created->id.'/products?problems=1')->json('rows') as $row) {
            $rows[$row['sku']] = $row;
        }

        $this->assertSame(['pepita_missing_category'], $rows['ORPHAN']['reasons']);
        $this->getJson('/app/channels/feeds/'.$created->id.'/products')->assertJsonPath('summary.problems', 1);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function vatRates(): array
    {
        return [
            'whole' => [2700, '27'],
            'half' => [550, '5.5'],
            'two decimals' => [1825, '18.25'],
            'five' => [500, '5'],
            'small' => [5, '0.05'],
            'zero' => [0, '0'],
            'full' => [10000, '100'],
        ];
    }

    #[DataProvider('vatRates')]
    public function test_the_vat_percent_is_formatted_without_floating_point(int $basisPoints, string $expected): void
    {
        $this->assertSame($expected, FeedItemFactory::formatBasisPoints($basisPoints));
    }

    public function test_urls_lose_control_and_whitespace_characters_and_skus_are_encoded(): void
    {
        $this->assertSame('https://shop.example.com/p/ab', FeedText::url("https://shop.example.com/p/a \t\x07\u{200B}b\n"));

        $this->pepitaProduct('SKU 1');
        $created = $this->createFeed();
        $product = $this->xml($created->url)->children(self::NAMESPACE)->Product;

        $this->assertSame('https://shop.example.com/p/SKU%201', (string) $product->ProductUrl);
        $this->assertSame('https://cdn.example.com/i/SKU%201.jpg', (string) $product->Photos->Photo->Url);
    }

    public function test_the_stock_feed_skips_products_created_after_the_last_full_fetch(): void
    {
        $first = $this->pepitaProduct('OLD-1');
        $created = $this->createFeed();

        $this->assertSame(['vd-'.$first], $this->ids($this->xml((string) $created->stockUrl)));

        $this->xml($created->url);
        $second = $this->pepitaProduct('NEW-1');

        $before = $this->ids($this->xml((string) $created->stockUrl));
        $this->assertContains('vd-'.$first, $before);
        $this->assertNotContains('vd-'.$second, $before);
        $fullIds = $this->ids($this->xml($created->url));
        $stockIds = $this->ids($this->xml((string) $created->stockUrl));

        $this->assertCount(2, $fullIds);
        $this->assertContains('vd-'.$second, $fullIds);
        $this->assertSame($fullIds, $stockIds);
    }

    public function test_the_stock_address_does_not_serve_other_formats(): void
    {
        $this->pepitaProduct('SKU-1');
        $google = $this->app->make(FeedProfiles::class)->create('Google', 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg');
        $token = $this->tokenOf($google->url);

        $this->get('/feeds/channels/'.$token.'/stock.xml')->assertNotFound();
        $this->get('/feeds/channels/'.str_repeat('a', 48).'/stock.xml')->assertNotFound();
    }

    public function test_a_disabled_profile_and_a_rotated_token_stop_serving_the_stock_address(): void
    {
        $this->pepitaProduct('SKU-1');
        $created = $this->createFeed();
        $this->get((string) $created->stockUrl)->assertOk();

        $rotated = $this->app->make(FeedProfiles::class)->rotate($created->id);
        $this->get((string) $created->stockUrl)->assertNotFound();
        $this->get((string) $rotated->stockUrl)->assertOk();

        $this->app->make(FeedProfiles::class)->setEnabled($created->id, false);
        $this->get((string) $rotated->stockUrl)->assertNotFound();
        $this->get($rotated->url)->assertNotFound();
    }

    public function test_rotating_resets_the_full_fetch_marker(): void
    {
        $this->pepitaProduct('SKU-1');
        $created = $this->createFeed();
        $this->xml($created->url);

        $profile = FeedProfile::query()->findOrFail($created->id);
        $this->assertNotNull($profile->full_fetched_at);
        $this->assertNotNull($profile->full_max_product_id);

        $this->app->make(FeedProfiles::class)->rotate($created->id);

        $profile->refresh();
        $this->assertNull($profile->full_fetched_at);
        $this->assertNull($profile->full_max_product_id);
    }

    public function test_another_tenants_products_never_appear(): void
    {
        [$otherTenant] = $this->tenantWithMember();
        $foreign = $this->product($otherTenant, 'FOREIGN-1', 100000, description: 'Foreign');
        DB::table('catalog_products')->where('id', $foreign)->update(['category_id' => $this->category($otherTenant, 'Other'), 'vat_rate_code' => 'standard']);
        $mine = $this->pepitaProduct('MINE-1');
        $created = $this->createFeed();

        $this->assertSame(['vd-'.$mine], $this->ids($this->xml($created->url)));
        $this->assertSame(['vd-'.$mine], $this->ids($this->xml((string) $created->stockUrl)));
    }

    public function test_the_shipping_delay_is_validated_and_only_for_pepita(): void
    {
        foreach ([-1, 366] as $delay) {
            try {
                $this->createFeed($delay, 'Bad '.$delay);
                $this->fail('The delay should be rejected.');
            } catch (InvalidFeedOperation $exception) {
                $this->assertSame('invalid_delay', $exception->reason());
            }
        }

        try {
            $this->app->make(FeedProfiles::class)->create('Meta', 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg', format: FeedProfiles::FORMAT_META_CSV, shippingDelayDays: 2);
            $this->fail('The delay is only for Pepita feeds.');
        } catch (InvalidFeedOperation $exception) {
            $this->assertSame('invalid_delay', $exception->reason());
        }

        $this->assertSame(0, FeedProfile::query()->where('tenant_id', $this->tenantId)->count());
    }

    public function test_the_http_create_reveals_both_addresses_once(): void
    {
        $response = $this->postJson('/app/channels/feeds', [
            'name' => 'Pepita http',
            'locale' => 'hu',
            'currency_code' => 'HUF',
            'link_template' => 'https://shop.example.com/p/{sku}',
            'image_template' => 'https://cdn.example.com/i/{sku}.jpg',
            'format' => 'pepita_xml',
            'shipping_delay_days' => 2,
        ]);

        $response->assertCreated();
        $this->assertStringEndsWith('.xml', (string) $response->json('url'));
        $this->assertStringEndsWith('/stock.xml', (string) $response->json('stock_url'));

        $list = $this->getJson('/app/channels/feeds');
        $this->assertSame(2, $list->json('profiles.0.shipping_delay_days'));
        $this->assertStringNotContainsString('stock.xml', (string) $list->getContent());
    }
}

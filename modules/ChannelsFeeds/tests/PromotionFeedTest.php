<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use App\Models\User;
use FountainTrade\ChannelsFeeds\Models\FeedPromotion;
use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;
use Tests\TestCase;

final class PromotionFeedTest extends TestCase
{
    use FeedsFixtures;
    use RefreshDatabase;

    private const string PEPITA = 'https://pepita.hu/feed/1.0';

    private int $tenantId;

    private User $owner;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed('FountainTrade\Core\Database\Seeders\CountryVatSeeder');
        $this->enableFeature('channels.feeds');
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $this->tenantId, 'key' => 'feeds-promo-'.$this->tenantId]]);
        $this->actingAs($this->owner);

        $this->productId = $this->product($this->tenantId, 'SKU-1', 1270, barcode: '5901234123457', description: 'Solid');
        $category = (int) DB::table('catalog_categories')->insertGetId(['tenant_id' => $this->tenantId, 'name' => 'Chairs', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('catalog_products')->where('id', $this->productId)->update(['category_id' => $category, 'vat_rate_code' => 'standard']);
    }

    private function promote(string $price, ?string $from = null, ?string $to = null): void
    {
        $this->actingAs($this->owner)->postJson('/app/channels/feeds/promotions/'.$this->productId, ['price' => $price, 'starts_at' => $from, 'ends_at' => $to])->assertOk();
    }

    private function feedUrl(string $format): string
    {
        return $this->app->make(FeedProfiles::class)->create('Feed '.$format.' '.bin2hex(random_bytes(3)), 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg', format: $format)->url;
    }

    private function google(): SimpleXMLElement
    {
        $xml = new SimpleXMLElement($this->get($this->feedUrl(FeedProfiles::FORMAT_GOOGLE_MERCHANT))->assertOk()->streamedContent());

        return $xml->channel->item[0]->children('g', true);
    }

    public function test_an_active_promotion_with_a_window_goes_into_the_google_feed(): void
    {
        $this->promote('990', now()->subDay()->format('Y-m-d\TH:i'), now()->addDay()->format('Y-m-d\TH:i'));

        $item = $this->google();

        $this->assertSame('1270 HUF', (string) $item->price);
        $this->assertSame('990 HUF', (string) $item->sale_price);
        $this->assertMatchesRegularExpression('#^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}[+-]\d{2}:\d{2}/\d{4}-\d{2}-\d{2}T\d{2}:\d{2}[+-]\d{2}:\d{2}$#', (string) $item->sale_price_effective_date);
    }

    public function test_a_promotion_without_a_window_has_no_effective_date(): void
    {
        $this->promote('990');

        $item = $this->google();

        $this->assertSame('990 HUF', (string) $item->sale_price);
        $this->assertSame('', (string) $item->sale_price_effective_date);
    }

    public function test_an_expired_or_future_promotion_is_not_in_the_feed(): void
    {
        $this->promote('990', now()->subDays(3)->format('Y-m-d\TH:i'), now()->subDay()->format('Y-m-d\TH:i'));
        $this->assertCount(0, $this->google()->sale_price);

        $this->promote('990', now()->addDay()->format('Y-m-d\TH:i'), now()->addDays(3)->format('Y-m-d\TH:i'));
        $this->assertCount(0, $this->google()->sale_price);
    }

    public function test_a_promotion_that_is_no_longer_below_the_regular_price_is_ignored(): void
    {
        $this->promote('990');
        DB::table('catalog_products')->where('id', $this->productId)->update(['sale_price_gross' => 900]);

        $this->assertCount(0, $this->google()->sale_price);
    }

    public function test_the_meta_csv_has_the_sale_columns(): void
    {
        $this->promote('990');

        $content = $this->get($this->feedUrl(FeedProfiles::FORMAT_META_CSV))->assertOk()->streamedContent();

        $this->assertStringContainsString('"sale_price","sale_price_effective_date"', $content);
        $this->assertStringContainsString('"990 HUF",""', $content);
    }

    public function test_the_pepita_feeds_carry_the_discounted_price_after_the_regular_one(): void
    {
        $this->promote('990');
        $created = $this->app->make(FeedProfiles::class)->create('Pepita', 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg', format: FeedProfiles::FORMAT_PEPITA_XML);

        foreach ([[$created->url, ['Currency', 'Price', 'VatPercent', 'DiscountedPrice']], [(string) $created->stockUrl, ['Currency', 'Price', 'DiscountedPrice']]] as [$url, $expected]) {
            $xml = new SimpleXMLElement($this->get($url)->assertOk()->streamedContent());
            $prices = $xml->children(self::PEPITA)->Product->children(self::PEPITA)->Prices;
            $names = [];

            foreach ($prices->children(self::PEPITA) as $child) {
                $names[] = $child->getName();
            }

            $this->assertSame($expected, $names);
            $this->assertSame('990', (string) $prices->children(self::PEPITA)->DiscountedPrice);
        }
    }

    public function test_the_promotion_is_validated_and_scoped_to_the_tenant(): void
    {
        foreach (['1270', '1500', '0', 'abc'] as $price) {
            $this->actingAs($this->owner)->postJson('/app/channels/feeds/promotions/'.$this->productId, ['price' => $price])->assertUnprocessable()->assertJsonPath('reason', 'invalid_promotion');
        }

        $this->actingAs($this->owner)->postJson('/app/channels/feeds/promotions/'.$this->productId, ['price' => '990', 'starts_at' => '2030-02-01T00:00', 'ends_at' => '2030-01-01T00:00'])->assertUnprocessable()->assertJsonPath('reason', 'invalid_promotion');
        $this->actingAs($this->owner)->postJson('/app/channels/feeds/promotions/999999', ['price' => '990'])->assertUnprocessable()->assertJsonPath('reason', 'invalid_promotion_product');

        [$otherTenant, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenant);
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $otherTenant, 'key' => 'feeds-promo-'.$otherTenant]]);
        $this->actingAs($otherOwner)->postJson('/app/channels/feeds/promotions/'.$this->productId, ['price' => '990'])->assertUnprocessable()->assertJsonPath('reason', 'invalid_promotion_product');

        $this->assertSame(0, FeedPromotion::query()->withoutGlobalScopes()->count());
    }

    public function test_it_can_be_cleared_and_shows_on_the_product_rows(): void
    {
        $profile = $this->app->make(FeedProfiles::class)->create('Main', 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg')->id;
        $this->promote('990');

        $rows = $this->actingAs($this->owner)->getJson('/app/channels/feeds/'.$profile.'/products')->assertOk()->json('rows');
        $this->assertSame('990', $rows[0]['promotion']['price']);
        $this->assertTrue($rows[0]['promotion']['active']);

        $this->actingAs($this->owner)->deleteJson('/app/channels/feeds/promotions/'.$this->productId)->assertOk();

        $this->assertNull($this->actingAs($this->owner)->getJson('/app/channels/feeds/'.$profile.'/products')->json('rows.0.promotion'));
        $this->assertCount(0, $this->google()->sale_price);
    }

    public function test_a_cashier_cannot_set_a_promotion(): void
    {
        $cashier = $this->addMember($this->tenantId, SystemRole::Cashier);

        $this->actingAs($cashier)->postJson('/app/channels/feeds/promotions/'.$this->productId, ['price' => '990'])->assertForbidden();
        $this->assertSame(0, FeedPromotion::query()->count());
    }
}

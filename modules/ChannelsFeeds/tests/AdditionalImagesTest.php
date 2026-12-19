<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Tests;

use App\Models\User;
use FountainTrade\ChannelsFeeds\InvalidFeedOperation;
use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;
use Tests\TestCase;

final class AdditionalImagesTest extends TestCase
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
        $this->withSession(['auth.password_confirmed_at' => time(), 'core.tenant' => ['tenant_id' => $this->tenantId, 'key' => 'feeds-images-'.$this->tenantId]]);
        $this->actingAs($this->owner);
    }

    private function create(string $format, ?string $template, int $count): string
    {
        return $this->app->make(FeedProfiles::class)->create('Feed '.$format, 'hu', 'HUF', 'https://shop.example.com/p/{sku}', 'https://cdn.example.com/i/{sku}.jpg', format: $format, additionalImageTemplate: $template, additionalImageCount: $count)->url;
    }

    public function test_the_google_feed_lists_the_additional_images_in_order(): void
    {
        $this->product($this->tenantId, 'SKU 1', 1000, barcode: '5901234123457');
        $url = $this->create(FeedProfiles::FORMAT_GOOGLE_MERCHANT, 'https://cdn.example.com/i/{sku}-{n}.jpg', 2);

        $xml = new SimpleXMLElement($this->get($url)->assertOk()->streamedContent());
        $images = [];

        foreach ($xml->channel->item[0]->children('g', true)->additional_image_link as $image) {
            $images[] = (string) $image;
        }

        $this->assertSame(['https://cdn.example.com/i/SKU%201-1.jpg', 'https://cdn.example.com/i/SKU%201-2.jpg'], $images);
        $this->assertSame('https://cdn.example.com/i/SKU%201.jpg', (string) $xml->channel->item[0]->children('g', true)->image_link);
    }

    public function test_without_a_template_there_are_no_additional_images(): void
    {
        $this->product($this->tenantId, 'SKU-1', 1000, barcode: '5901234123457');
        $url = $this->create(FeedProfiles::FORMAT_GOOGLE_MERCHANT, null, 0);

        $xml = new SimpleXMLElement($this->get($url)->assertOk()->streamedContent());

        $this->assertCount(0, $xml->channel->item[0]->children('g', true)->additional_image_link);
    }

    public function test_the_pepita_feed_writes_the_primary_photo_first_and_the_others_as_not_primary(): void
    {
        $id = $this->product($this->tenantId, 'SKU-1', 1270, barcode: '5901234123457', description: 'Solid');
        $category = (int) DB::table('catalog_categories')->insertGetId(['tenant_id' => $this->tenantId, 'name' => 'Chairs', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('catalog_products')->where('id', $id)->update(['category_id' => $category, 'vat_rate_code' => 'standard']);
        $url = $this->create(FeedProfiles::FORMAT_PEPITA_XML, 'https://cdn.example.com/i/{sku}-{n}.jpg', 2);

        $ns = 'https://pepita.hu/feed/1.0';
        $xml = new SimpleXMLElement($this->get($url)->assertOk()->streamedContent());
        $photos = [];

        foreach ($xml->children($ns)->Product->children($ns)->Photos->children($ns)->Photo as $photo) {
            $photo = $photo->children($ns);
            $photos[] = [(string) $photo->Url, (string) $photo->IsPrimary];
        }

        $this->assertSame([
            ['https://cdn.example.com/i/SKU-1.jpg', 'true'],
            ['https://cdn.example.com/i/SKU-1-1.jpg', 'false'],
            ['https://cdn.example.com/i/SKU-1-2.jpg', 'false'],
        ], $photos);
    }

    public function test_the_additional_image_settings_are_validated(): void
    {
        $cases = [
            'count without template' => [FeedProfiles::FORMAT_GOOGLE_MERCHANT, null, 2],
            'template without count' => [FeedProfiles::FORMAT_GOOGLE_MERCHANT, 'https://cdn.example.com/i/{sku}-{n}.jpg', 0],
            'too many' => [FeedProfiles::FORMAT_GOOGLE_MERCHANT, 'https://cdn.example.com/i/{sku}-{n}.jpg', 10],
            'not https' => [FeedProfiles::FORMAT_GOOGLE_MERCHANT, 'http://cdn.example.com/i/{sku}-{n}.jpg', 2],
            'meta feed' => [FeedProfiles::FORMAT_META_CSV, 'https://cdn.example.com/i/{sku}-{n}.jpg', 2],
        ];

        foreach ($cases as $label => [$format, $template, $count]) {
            try {
                $this->create($format, $template, $count);
                $this->fail('Expected a rejection for: '.$label);
            } catch (InvalidFeedOperation $exception) {
                $this->assertSame('invalid_additional_images', $exception->reason(), $label);
            }
        }
    }
}

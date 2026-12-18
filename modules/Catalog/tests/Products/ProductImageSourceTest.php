<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductImageFile;
use FountainTrade\Catalog\Contracts\ProductImageSize;
use FountainTrade\Catalog\Contracts\ProductImageSource;
use FountainTrade\Catalog\Contracts\ProductImageUrl;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\ProductImages;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

final class ProductImageSourceTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    private int $tenantId;

    private ProductImageSource $source;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        config(['catalog.images.disk' => 's3', 'catalog.images.channel_url_seconds' => 300]);
        [$this->tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
        $this->source = $this->app->make(ProductImageSource::class);
    }

    public function test_the_container_resolves_the_contract(): void
    {
        $this->assertInstanceOf(ProductImageSource::class, $this->source);
    }

    public function test_a_signed_url_is_issued_for_each_size_and_serves_the_webp_without_a_session(): void
    {
        $product = $this->productWithImage($this->tenantId);

        foreach (['thumb' => 160, 'medium' => 640, 'original' => 800] as $name => $width) {
            $issued = $this->source->temporaryUrl($product->id, ProductImageSize::from($name));

            $this->assertInstanceOf(ProductImageUrl::class, $issued);
            $this->assertSame($product->image_version, $issued->version);
            $this->assertSame('image/webp', $issued->mimeType);

            $response = $this->get($issued->url)->assertOk();
            $response->assertHeader('Content-Type', 'image/webp');
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertNull($response->headers->get('Set-Cookie'));
            $info = getimagesizefromstring($response->streamedContent());
            $this->assertIsArray($info);
            $this->assertSame(IMAGETYPE_WEBP, $info[2]);
            $this->assertSame($width, $info[0]);
        }
    }

    public function test_the_url_does_not_reveal_the_storage_key_or_path(): void
    {
        $product = $this->productWithImage($this->tenantId);
        $issued = $this->source->temporaryUrl($product->id, ProductImageSize::Medium);

        $this->assertInstanceOf(ProductImageUrl::class, $issued);
        $path = ProductImages::path($this->tenantId, $product->id, (string) $product->image_version, 'medium');
        $this->assertStringNotContainsString($path, $issued->url);
        $this->assertStringNotContainsString('tenants/', $issued->url);
        $this->assertStringNotContainsString('.webp', $issued->url);
        $this->assertStringNotContainsString($issued->url, print_r($issued, true));
    }

    public function test_the_lifetime_is_configurable_clamped_and_enforced(): void
    {
        $product = $this->productWithImage($this->tenantId);
        $this->travelTo('2026-12-18 10:00:00');

        config(['catalog.images.channel_url_seconds' => 120]);
        $issued = $this->source->temporaryUrl($product->id, ProductImageSize::Thumb);
        $this->assertInstanceOf(ProductImageUrl::class, $issued);
        $this->assertSame(120, (int) now()->diffInSeconds($issued->expiresAt, false));

        $this->travel(119)->seconds();
        $this->get($issued->url)->assertOk();
        $this->travel(2)->seconds();
        $this->get($issued->url)->assertForbidden();

        config(['catalog.images.channel_url_seconds' => 1]);
        $short = $this->source->temporaryUrl($product->id, ProductImageSize::Thumb);
        $this->assertInstanceOf(ProductImageUrl::class, $short);
        $this->assertSame(30, (int) now()->diffInSeconds($short->expiresAt, false));

        config(['catalog.images.channel_url_seconds' => 999999]);
        $long = $this->source->temporaryUrl($product->id, ProductImageSize::Thumb);
        $this->assertInstanceOf(ProductImageUrl::class, $long);
        $this->assertSame(3600, (int) now()->diffInSeconds($long->expiresAt, false));
    }

    public function test_a_tampered_url_is_rejected(): void
    {
        $product = $this->productWithImage($this->tenantId);
        $issued = $this->source->temporaryUrl($product->id, ProductImageSize::Thumb);
        $this->assertInstanceOf(ProductImageUrl::class, $issued);

        $this->get(str_replace('/thumb?', '/original?', $issued->url))->assertForbidden();
        $this->get((string) preg_replace('/signature=[a-f0-9]+/', 'signature=deadbeef', $issued->url))->assertForbidden();
        $this->get(preg_replace('/\?.*$/', '', $issued->url) ?? '')->assertForbidden();
    }

    public function test_a_replaced_or_removed_image_invalidates_issued_urls(): void
    {
        $product = $this->productWithImage($this->tenantId);
        $issued = $this->source->temporaryUrl($product->id, ProductImageSize::Thumb);
        $this->assertInstanceOf(ProductImageUrl::class, $issued);

        $images = $this->app->make(ProductImages::class);
        $images->store($product, UploadedFile::fake()->image('new.png', 300, 300), null);
        $this->get($issued->url)->assertNotFound();

        $fresh = $this->source->temporaryUrl($product->id, ProductImageSize::Thumb);
        $this->assertInstanceOf(ProductImageUrl::class, $fresh);
        $this->get($fresh->url)->assertOk();

        $images->remove($product, null);
        $this->get($fresh->url)->assertNotFound();
        $this->assertNull($this->source->temporaryUrl($product->id, ProductImageSize::Thumb));
    }

    public function test_an_archived_product_gets_no_image_and_issued_urls_stop_working(): void
    {
        $product = $this->productWithImage($this->tenantId);
        $issued = $this->source->temporaryUrl($product->id, ProductImageSize::Thumb);
        $this->assertInstanceOf(ProductImageUrl::class, $issued);

        Product::forTenant($this->tenantId, static fn (): ?bool => $product->delete());

        $this->assertNull($this->source->temporaryUrl($product->id, ProductImageSize::Thumb));
        $this->assertNull($this->source->open($product->id, ProductImageSize::Thumb));
        $this->get($issued->url)->assertNotFound();
    }

    public function test_missing_products_images_and_files_give_null_not_an_error(): void
    {
        $withoutImage = $this->createProduct($this->tenantId);
        $withImage = $this->productWithImage($this->tenantId);

        foreach ([999999, '999999', 'abc', '1; DROP TABLE x', '', -5] as $id) {
            $this->assertNull($this->source->temporaryUrl($id, ProductImageSize::Thumb));
            $this->assertNull($this->source->open($id, ProductImageSize::Thumb));
        }

        $this->assertNull($this->source->temporaryUrl($withoutImage->id, ProductImageSize::Thumb));
        $this->assertNull($this->source->open($withoutImage->id, ProductImageSize::Thumb));

        Storage::disk('s3')->delete(ProductImages::path($this->tenantId, $withImage->id, (string) $withImage->image_version, 'medium'));
        $this->assertNull($this->source->temporaryUrl($withImage->id, ProductImageSize::Medium));
        $this->assertNull($this->source->open($withImage->id, ProductImageSize::Medium));
        $this->assertNotNull($this->source->temporaryUrl($withImage->id, ProductImageSize::Thumb));
    }

    public function test_open_returns_the_webp_stream_of_the_requested_size(): void
    {
        $product = $this->productWithImage($this->tenantId);

        $file = $this->source->open((string) $product->id, ProductImageSize::Thumb);

        $this->assertInstanceOf(ProductImageFile::class, $file);
        $this->assertSame($product->image_version, $file->version);
        $this->assertSame('image/webp', $file->mimeType);
        $this->assertSame(ProductImageSize::Thumb, $file->size);
        $bytes = stream_get_contents($file->stream);
        fclose($file->stream);
        $info = getimagesizefromstring((string) $bytes);
        $this->assertIsArray($info);
        $this->assertSame([IMAGETYPE_WEBP, 160], [$info[2], $info[0]]);
    }

    public function test_another_tenants_product_is_not_reachable_through_the_contract(): void
    {
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $foreign = $this->productWithImage($otherTenantId);
        $own = $this->productWithImage($this->tenantId);

        $this->assertNull($this->source->temporaryUrl($foreign->id, ProductImageSize::Thumb));
        $this->assertNull($this->source->open($foreign->id, ProductImageSize::Thumb));
        $this->assertNotNull($this->source->temporaryUrl($own->id, ProductImageSize::Thumb));

        $this->actAsTenant($otherTenantId);
        $this->assertNull($this->source->temporaryUrl($own->id, ProductImageSize::Thumb));
        $this->assertNotNull($this->source->temporaryUrl($foreign->id, ProductImageSize::Thumb));
    }

    public function test_a_signed_url_cannot_be_forged_across_tenants(): void
    {
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $foreign = $this->productWithImage($otherTenantId);

        $forged = URL::temporarySignedRoute('catalog.channel-images.show', now()->addMinutes(5), [
            'tenant' => $this->tenantId,
            'product' => $foreign->id,
            'version' => $foreign->image_version,
            'size' => 'thumb',
        ]);
        $this->get($forged)->assertNotFound();

        $genuine = URL::temporarySignedRoute('catalog.channel-images.show', now()->addMinutes(5), [
            'tenant' => $otherTenantId,
            'product' => $foreign->id,
            'version' => $foreign->image_version,
            'size' => 'thumb',
        ]);
        $this->get($genuine)->assertOk();

        $unknownTenant = URL::temporarySignedRoute('catalog.channel-images.show', now()->addMinutes(5), [
            'tenant' => 987654321,
            'product' => $foreign->id,
            'version' => $foreign->image_version,
            'size' => 'thumb',
        ]);
        $this->get($unknownTenant)->assertNotFound();

        $huge = URL::temporarySignedRoute('catalog.channel-images.show', now()->addMinutes(5), [
            'tenant' => '99999999999999999999999',
            'product' => $foreign->id,
            'version' => $foreign->image_version,
            'size' => 'thumb',
        ]);
        $this->get($huge)->assertNotFound();
    }

    public function test_a_validly_signed_url_with_an_unknown_size_or_version_is_not_found(): void
    {
        $product = $this->productWithImage($this->tenantId);

        foreach ([['size' => 'huge', 'version' => $product->image_version], ['size' => 'thumb', 'version' => 'zzzz'], ['size' => 'THUMB', 'version' => $product->image_version]] as $override) {
            $url = URL::temporarySignedRoute('catalog.channel-images.show', now()->addMinutes(5), [
                'tenant' => $this->tenantId,
                'product' => $product->id,
                ...$override,
            ]);

            $this->get($url)->assertNotFound();
        }
    }

    public function test_the_contract_filters_by_tenant_id_explicitly_even_without_the_global_scope(): void
    {
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $foreign = $this->productWithImage($otherTenantId);

        $this->assertNull($this->source->temporaryUrl($foreign->id, ProductImageSize::Original));
        $this->assertNull($this->source->open($foreign->id, ProductImageSize::Original));

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $this->source->temporaryUrl($foreign->id, ProductImageSize::Original);

        $productQueries = array_values(array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'catalog_products')));
        $this->assertNotEmpty($productQueries);

        foreach ($productQueries as $sql) {
            $this->assertGreaterThanOrEqual(2, substr_count($sql, 'tenant_id'));
        }
    }

    public function test_a_tenant_without_the_catalog_module_gets_a_typed_error_and_no_image(): void
    {
        $product = $this->productWithImage($this->tenantId);
        $issued = $this->source->temporaryUrl($product->id, ProductImageSize::Thumb);
        $this->assertInstanceOf(ProductImageUrl::class, $issued);

        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'catalog');

        $this->get($issued->url)->assertNotFound();

        $this->expectException(CatalogUnavailable::class);
        $this->source->temporaryUrl($product->id, ProductImageSize::Thumb);
    }

    public function test_the_contract_needs_a_tenant_context(): void
    {
        $product = $this->productWithImage($this->tenantId);
        $this->app->make(ManagesTenantContext::class)->clear();

        $this->expectException(MissingTenantContext::class);
        $this->source->temporaryUrl($product->id, ProductImageSize::Thumb);
    }

    private function productWithImage(int $tenantId): Product
    {
        $product = $this->createProduct($tenantId);
        $images = $this->app->make(ProductImages::class);

        Product::forTenant($tenantId, static function () use ($images, $product): void {
            $images->store($product, UploadedFile::fake()->image('photo.jpg', 800, 600), null);
        });

        return $product;
    }
}

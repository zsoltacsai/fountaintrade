<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Products;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\ProductDeletion;
use FountainTrade\Catalog\Services\ProductImages;
use FountainTrade\Catalog\Tests\Concerns\InteractsWithCatalogTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class ProductImageTest extends TestCase
{
    use InteractsWithCatalogTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
        config(['catalog.images.disk' => 's3']);
    }

    public function test_an_upload_is_stored_in_three_webp_sizes_under_the_tenant_path_without_upscaling(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($manager)->postJson(
            route('catalog.products.image.store', ['product' => $product->id]),
            ['image' => UploadedFile::fake()->image('photo.jpg', 800, 600)],
        )->assertCreated();

        $version = (string) $response->json('image_version');
        $this->assertSame($version, $product->refresh()->image_version);

        foreach (['thumb' => [160, 120], 'medium' => [640, 480], 'original' => [800, 600]] as $size => [$width, $height]) {
            $path = ProductImages::path($tenantId, $product->id, $version, $size);
            Storage::disk('s3')->assertExists($path);
            $this->assertStringStartsWith('tenants/'.$tenantId.'/catalog/products/'.$product->id.'/', $path);
            $info = getimagesizefromstring((string) Storage::disk('s3')->get($path));
            $this->assertIsArray($info);
            $this->assertSame(IMAGETYPE_WEBP, $info[2]);
            $this->assertSame([$width, $height], [$info[0], $info[1]]);
        }

        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.product.image_set', 'subject_id' => $product->id]);
        $this->assertTrue($this->app->make(ProductCatalog::class)->find($product->id)->hasImage);
    }

    public function test_the_image_is_stored_on_the_configured_image_disk(): void
    {
        Storage::fake('files');
        config(['catalog.images.disk' => 'files']);
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);

        $version = (string) $this->actingAs($manager)->postJson(
            route('catalog.products.image.store', ['product' => $product->id]),
            ['image' => UploadedFile::fake()->image('photo.jpg', 200, 200)],
        )->assertCreated()->json('image_version');

        $path = ProductImages::path($tenantId, $product->id, $version, 'thumb');
        Storage::disk('files')->assertExists($path);
        Storage::disk('s3')->assertMissing($path);
    }

    public function test_replacing_and_removing_the_image_deletes_the_previous_files(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $url = route('catalog.products.image.store', ['product' => $product->id]);

        $first = (string) $this->actingAs($manager)->postJson($url, ['image' => UploadedFile::fake()->image('a.png', 200, 200)])->json('image_version');
        $second = (string) $this->actingAs($manager)->postJson($url, ['image' => UploadedFile::fake()->image('b.jpg', 200, 200)])->json('image_version');

        $this->assertNotSame($first, $second);
        Storage::disk('s3')->assertMissing(ProductImages::path($tenantId, $product->id, $first, 'thumb'));
        Storage::disk('s3')->assertExists(ProductImages::path($tenantId, $product->id, $second, 'thumb'));

        $this->actingAs($manager)->deleteJson(route('catalog.products.image.destroy', ['product' => $product->id]))->assertOk();

        $this->assertNull($product->refresh()->image_version);
        Storage::disk('s3')->assertMissing(ProductImages::path($tenantId, $product->id, $second, 'original'));
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'catalog.product.image_removed', 'subject_id' => $product->id]);
    }

    public function test_invalid_uploads_are_rejected_and_leave_no_files(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $url = route('catalog.products.image.store', ['product' => $product->id]);

        $this->actingAs($manager)->postJson($url, ['image' => UploadedFile::fake()->createWithContent('note.jpg', 'not an image')])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->actingAs($manager)->postJson($url, ['image' => UploadedFile::fake()->image('anim.gif', 50, 50)])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->actingAs($manager)->postJson($url, ['image' => UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg')])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->actingAs($manager)->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->assertNull($product->refresh()->image_version);
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_the_image_is_served_with_cache_headers_and_is_tenant_isolated(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId, $other] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $version = (string) $this->actingAs($manager)->postJson(route('catalog.products.image.store', ['product' => $product->id]), ['image' => UploadedFile::fake()->image('a.jpg', 300, 300)])->json('image_version');
        $show = route('catalog.products.image.show', ['product' => $product->id, 'size' => 'thumb']);

        $response = $this->actingAs($manager)->get($show)->assertOk();
        $this->assertSame('image/webp', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $served = getimagesizefromstring($response->streamedContent());
        $this->assertIsArray($served);
        $this->assertSame(IMAGETYPE_WEBP, $served[2]);

        $this->actingAs($manager)->withHeaders(['If-None-Match' => '"'.$version.'-thumb"'])->get($show)->assertStatus(304);
        $this->actingAs($manager)->get(route('catalog.products.image.show', ['product' => $product->id, 'size' => 'huge']))->assertNotFound();

        $this->actAsTenant($otherTenantId);
        $this->actingAs($other)->get($show)->assertNotFound();
        $this->actingAs($other)->deleteJson(route('catalog.products.image.destroy', ['product' => $product->id]))->assertNotFound();
        $this->assertSame($version, $product->refresh()->image_version);
    }

    public function test_only_managers_change_the_image_and_a_product_without_one_returns_404(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $cashier = User::factory()->create();
        $this->joinCatalogTenant($tenantId, $cashier, SystemRole::Cashier);
        $this->actAsTenant($tenantId);

        $this->actingAs($cashier)->postJson(route('catalog.products.image.store', ['product' => $product->id]), ['image' => UploadedFile::fake()->image('a.jpg', 50, 50)])->assertForbidden();
        $this->actingAs($manager)->get(route('catalog.products.image.show', ['product' => $product->id, 'size' => 'thumb']))->assertNotFound();
    }

    public function test_an_archived_product_keeps_and_still_serves_its_image_but_cannot_change_it(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager)->postJson(route('catalog.products.image.store', ['product' => $product->id]), ['image' => UploadedFile::fake()->image('a.jpg', 100, 100)])->assertCreated();
        $this->actingAs($manager)->deleteJson(route('catalog.products.destroy', ['product' => $product->id]))->assertOk();

        $this->actingAs($manager)->get(route('catalog.products.image.show', ['product' => $product->id, 'size' => 'thumb']))->assertOk();
        $this->actingAs($manager)->postJson(route('catalog.products.image.store', ['product' => $product->id]), ['image' => UploadedFile::fake()->image('b.jpg', 100, 100)])->assertNotFound();
        $this->assertNotNull(Product::withoutTenantScope()->onlyTrashed()->find($product->id)?->image_version);
    }

    public function test_a_missing_stored_file_is_a_404_not_a_server_error(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $version = (string) $this->actingAs($manager)->postJson(route('catalog.products.image.store', ['product' => $product->id]), ['image' => UploadedFile::fake()->image('a.jpg', 100, 100)])->json('image_version');
        Storage::disk('s3')->delete(ProductImages::path($tenantId, $product->id, $version, 'medium'));

        $this->actingAs($manager)->get(route('catalog.products.image.show', ['product' => $product->id, 'size' => 'medium']))->assertNotFound();
        $this->actingAs($manager)->get(route('catalog.products.image.show', ['product' => $product->id, 'size' => 'thumb']))->assertOk();
    }

    public function test_a_failing_cleanup_of_the_previous_version_is_logged_and_does_not_fail_the_replacement(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $this->actAsTenant($tenantId);
        $url = route('catalog.products.image.store', ['product' => $product->id]);
        $this->actingAs($manager)->postJson($url, ['image' => UploadedFile::fake()->image('a.jpg', 100, 100)])->assertCreated();

        $disk = Mockery::mock(Storage::disk('s3'))->makePartial();
        $disk->shouldReceive('delete')->andThrow(new RuntimeException('storage offline'));
        Storage::set('s3', $disk);
        Log::spy();

        $second = (string) $this->actingAs($manager)->postJson($url, ['image' => UploadedFile::fake()->image('b.jpg', 100, 100)])->assertCreated()->json('image_version');

        $this->assertSame($second, $product->refresh()->image_version);
        Log::getFacadeRoot()->shouldHaveReceived('warning')->once();
    }

    public function test_the_tenant_purge_removes_the_catalog_directory_even_without_a_recorded_image(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        Storage::disk('s3')->put('tenants/'.$tenantId.'/catalog/products/9/orphan-thumb.webp', 'x');

        $this->app->make(TenantDataPurge::class)->purge($tenantId);

        $this->assertSame([], Storage::disk('s3')->allFiles('tenants/'.$tenantId));
    }

    public function test_a_hard_delete_and_the_tenant_purge_remove_the_stored_files(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [$otherTenantId, $other] = $this->tenantWithMember(SystemRole::Manager);
        $product = $this->createProduct($tenantId);
        $second = $this->createProduct($tenantId, ['sku' => 'IMG-2']);
        $foreign = $this->createProduct($otherTenantId);

        foreach ([[$tenantId, $manager, $product], [$tenantId, $manager, $second], [$otherTenantId, $other, $foreign]] as [$tenant, $user, $item]) {
            $this->actAsTenant($tenant);
            $this->actingAs($user)->postJson(route('catalog.products.image.store', ['product' => $item->id]), ['image' => UploadedFile::fake()->image('a.jpg', 100, 100)])->assertCreated();
        }

        $this->actAsTenant($tenantId);
        $this->app->make(ProductDeletion::class)->delete($product, null);
        $this->assertSame([], Storage::disk('s3')->allFiles('tenants/'.$tenantId.'/catalog/products/'.$product->id));
        $this->assertNotSame([], Storage::disk('s3')->allFiles('tenants/'.$tenantId.'/catalog/products/'.$second->id));

        $this->app->make(TenantDataPurge::class)->purge($tenantId);

        $this->assertSame([], Storage::disk('s3')->allFiles('tenants/'.$tenantId));
        $this->assertNotSame([], Storage::disk('s3')->allFiles('tenants/'.$otherTenantId));
    }
}

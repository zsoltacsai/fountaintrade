<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Models\Product;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class ProductImages
{
    public function __construct(private FilesystemManager $storage, private AuditLog $audit) {}

    public function store(Product $product, UploadedFile $file, ?int $actorId): string
    {
        $source = $this->decode($file);
        $version = bin2hex(random_bytes(6));
        $disk = $this->disk();
        $written = [];

        try {
            foreach (self::sizes() as $size => $maximum) {
                $path = self::path($product->tenant_id, $product->id, $version, $size);

                if (! $disk->put($path, $this->encode($source, $maximum))) {
                    throw InvalidProductImage::because(InvalidProductImage::STORAGE);
                }

                $written[] = $path;
            }

            DB::connection()->transaction(function () use ($product, $version, $actorId): void {
                $locked = Product::query()->withTrashed()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();
                $previous = $locked->image_version;

                $locked->image_version = $version;
                $locked->save();
                $this->record('catalog.product.image_set', $locked, $version, $actorId);

                if ($previous !== null) {
                    DB::connection()->afterCommit(fn () => $this->deleteVersion($locked->tenant_id, $locked->id, $previous));
                }
            });
        } catch (Throwable $exception) {
            $disk->delete($written);

            throw $exception;
        }

        $product->image_version = $version;

        return $version;
    }

    public function remove(Product $product, ?int $actorId): void
    {
        DB::connection()->transaction(function () use ($product, $actorId): void {
            $locked = Product::query()->withTrashed()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();
            $previous = $locked->image_version;

            if ($previous === null) {
                return;
            }

            $locked->image_version = null;
            $locked->save();
            $this->record('catalog.product.image_removed', $locked, $previous, $actorId);
            DB::connection()->afterCommit(fn () => $this->deleteVersion($locked->tenant_id, $locked->id, $previous));
        });

        $product->image_version = null;
    }

    public function deleteAll(int $tenantId, int $productId): void
    {
        $this->disk()->deleteDirectory(self::directory($tenantId, $productId));
    }

    public function deleteTenant(int $tenantId): void
    {
        $this->disk()->deleteDirectory('tenants/'.$tenantId.'/catalog');
    }

    /**
     * @return resource|null
     */
    public function stream(Product $product, string $size)
    {
        if ($product->image_version === null || ! array_key_exists($size, self::sizes())) {
            return null;
        }

        $path = self::path($product->tenant_id, $product->id, $product->image_version, $size);

        try {
            $stream = $this->disk()->readStream($path);
        } catch (Throwable) {
            return null;
        }

        return is_resource($stream) ? $stream : null;
    }

    public function exists(Product $product, string $size): bool
    {
        if ($product->image_version === null || ! array_key_exists($size, self::sizes())) {
            return false;
        }

        try {
            return $this->disk()->exists(self::path($product->tenant_id, $product->id, $product->image_version, $size));
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, int>
     */
    public static function sizes(): array
    {
        /** @var array<string, int> $sizes */
        $sizes = config('catalog.images.sizes');

        return $sizes;
    }

    public static function path(int $tenantId, int $productId, string $version, string $size): string
    {
        return self::directory($tenantId, $productId).'/'.$version.'-'.$size.'.webp';
    }

    private static function directory(int $tenantId, int $productId): string
    {
        return 'tenants/'.$tenantId.'/catalog/products/'.$productId;
    }

    private function deleteVersion(int $tenantId, int $productId, string $version): void
    {
        try {
            $this->disk()->delete(array_map(
                static fn (string $size): string => self::path($tenantId, $productId, $version, $size),
                array_keys(self::sizes()),
            ));
        } catch (Throwable $exception) {
            Log::warning('The previous product image files could not be deleted.', [
                'tenant_id' => $tenantId,
                'product_id' => $productId,
                'image_version' => $version,
                'exception' => $exception::class,
            ]);
        }
    }

    private function disk(): Filesystem
    {
        return $this->storage->disk((string) config('catalog.images.disk'));
    }

    private function record(string $action, Product $product, string $version, ?int $actorId): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $product->tenant_id,
            actorId: $actorId,
            subjectType: 'catalog_product',
            subjectId: $product->id,
            context: ['product_id' => $product->id, 'sku' => $product->sku, 'image_version' => $version],
            occurredAt: now()->toImmutable(),
        ));
    }

    private function decode(UploadedFile $file): GdImage
    {
        $path = $file->getRealPath();
        $size = (int) $file->getSize();

        if ($path === false || $size <= 0) {
            throw InvalidProductImage::because(InvalidProductImage::UNREADABLE);
        }

        if ($size > (int) config('catalog.images.max_bytes')) {
            throw InvalidProductImage::because(InvalidProductImage::TOO_LARGE);
        }

        $info = @getimagesize($path);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw InvalidProductImage::because(InvalidProductImage::UNSUPPORTED);
        }

        if ($info[0] < 1 || $info[1] < 1 || (int) config('catalog.images.max_pixels') < $info[0] * $info[1]) {
            throw InvalidProductImage::because(InvalidProductImage::TOO_LARGE);
        }

        $bytes = file_get_contents($path);
        $image = $bytes === false ? false : @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            throw InvalidProductImage::because(InvalidProductImage::UNREADABLE);
        }

        imagepalettetotruecolor($image);

        return $info[2] === IMAGETYPE_JPEG ? $this->oriented($image, $path) : $image;
    }

    private function oriented(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180.0,
            6 => -90.0,
            8 => 90.0,
            default => 0.0,
        };

        if ($angle === 0.0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function encode(GdImage $source, int $maximum): string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1.0, $maximum / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($canvas === false) {
            throw InvalidProductImage::because(InvalidProductImage::UNREADABLE);
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        $encoded = imagewebp($canvas, null, (int) config('catalog.images.quality'));
        $bytes = (string) ob_get_clean();

        if (! $encoded || $bytes === '') {
            throw InvalidProductImage::because(InvalidProductImage::UNREADABLE);
        }

        return $bytes;
    }
}

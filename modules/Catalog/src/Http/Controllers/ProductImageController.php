<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Http\Requests\StoreProductImageRequest;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\InvalidProductImage;
use FountainTrade\Catalog\Services\ProductImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ProductImageController
{
    public function __construct(private ProductImages $images) {}

    public function store(StoreProductImageRequest $request, Product $product): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $file = $request->file('image');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['image' => __(InvalidProductImage::MESSAGE_KEYS[InvalidProductImage::UNREADABLE])]);
        }

        try {
            $version = $this->images->store($product, $file, self::actorId($request));
        } catch (InvalidProductImage $exception) {
            throw ValidationException::withMessages(['image' => __(InvalidProductImage::MESSAGE_KEYS[$exception->reason])]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['image_version' => $version], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.image.saved', ['name' => $product->name])]);

        return redirect()->route('catalog.products.index');
    }

    public function destroy(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $this->images->remove($product, self::actorId($request));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['image_version' => null]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.image.removed', ['name' => $product->name])]);

        return redirect()->route('catalog.products.index');
    }

    public function show(Request $request, Product $product, string $size): StreamedResponse|Response
    {
        Gate::authorize('catalog.products.view');

        $stream = $this->images->stream($product, $size);

        if ($stream === null) {
            abort(404);
        }

        $etag = '"'.$product->image_version.'-'.$size.'"';
        $headers = [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age='.(int) config('catalog.images.cache_seconds'),
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ];

        if ($request->header('If-None-Match') === $etag) {
            fclose($stream);

            return response('', 304, $headers);
        }

        return response()->stream(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, $headers);
    }

    private static function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}

<?php

declare(strict_types=1);

use FountainTrade\Catalog\Http\Controllers\ChannelProductImageController;
use FountainTrade\Catalog\Http\Controllers\ProductBarcodeController;
use FountainTrade\Catalog\Http\Controllers\ProductBrandController;
use FountainTrade\Catalog\Http\Controllers\ProductCategoryController;
use FountainTrade\Catalog\Http\Controllers\ProductController;
use FountainTrade\Catalog\Http\Controllers\ProductImageController;
use FountainTrade\Catalog\Http\Controllers\ProductLabelController;
use FountainTrade\Catalog\Http\Controllers\ProductPriceHistoryController;
use FountainTrade\Catalog\Http\Controllers\ProductVariantController;
use Illuminate\Support\Facades\Route;

Route::get('catalog/channel-images/{tenant}/{product}/{version}/{size}', ChannelProductImageController::class)
    ->middleware(['signed', 'throttle:300,1'])
    ->whereNumber('tenant')
    ->whereNumber('product')
    ->where('version', '[a-f0-9]+')
    ->where('size', 'thumb|medium|original')
    ->name('catalog.channel-images.show');

Route::middleware(['web', 'auth', 'verified', 'tenant', 'entitlement:catalog'])
    ->prefix('app/catalog')
    ->name('catalog.')
    ->group(function (): void {
        Route::get('products', [ProductController::class, 'index'])
            ->name('products.index');
        Route::post('products', [ProductController::class, 'store'])
            ->name('products.store');
        Route::put('products/{product}', [ProductController::class, 'update'])
            ->whereNumber('product')
            ->name('products.update');
        Route::delete('products/{product}', [ProductController::class, 'destroy'])
            ->whereNumber('product')
            ->name('products.destroy');
        Route::post('products/{product}/restore', [ProductController::class, 'restore'])
            ->whereNumber('product')
            ->withTrashed()
            ->name('products.restore');
        Route::post('products/{product}/image', [ProductImageController::class, 'store'])
            ->whereNumber('product')
            ->name('products.image.store');
        Route::delete('products/{product}/image', [ProductImageController::class, 'destroy'])
            ->whereNumber('product')
            ->name('products.image.destroy');
        Route::get('products/{product}/image/{size}', [ProductImageController::class, 'show'])
            ->whereNumber('product')
            ->where('size', 'thumb|medium|original')
            ->withTrashed()
            ->name('products.image.show');
        Route::get('labels', [ProductLabelController::class, 'index'])
            ->name('labels.index');
        Route::post('products/{product}/barcode', [ProductBarcodeController::class, 'store'])
            ->whereNumber('product')
            ->name('products.barcode.generate');
        Route::get('products/{product}/price-history', [ProductPriceHistoryController::class, 'show'])
            ->whereNumber('product')
            ->withTrashed()
            ->name('products.price-history');
        Route::get('products/{product}/variants', [ProductVariantController::class, 'index'])
            ->whereNumber('product')
            ->name('products.variants.index');
        Route::post('products/{product}/variants', [ProductVariantController::class, 'store'])
            ->whereNumber('product')
            ->name('products.variants.store');
        Route::put('products/{product}/variants/{variant}', [ProductVariantController::class, 'update'])
            ->whereNumber('product')
            ->whereNumber('variant')
            ->name('products.variants.update');
        Route::delete('products/{product}/variants/{variant}', [ProductVariantController::class, 'destroy'])
            ->whereNumber('product')
            ->whereNumber('variant')
            ->name('products.variants.destroy');
        Route::get('brands', [ProductBrandController::class, 'index'])
            ->name('brands.index');
        Route::post('brands', [ProductBrandController::class, 'store'])
            ->name('brands.store');
        Route::put('brands/{brand}', [ProductBrandController::class, 'update'])
            ->whereNumber('brand')
            ->name('brands.update');
        Route::delete('brands/{brand}', [ProductBrandController::class, 'destroy'])
            ->whereNumber('brand')
            ->name('brands.destroy');
        Route::post('brands/{brand}/restore', [ProductBrandController::class, 'restore'])
            ->whereNumber('brand')
            ->withTrashed()
            ->name('brands.restore');
        Route::get('categories', [ProductCategoryController::class, 'index'])
            ->name('categories.index');
        Route::post('categories', [ProductCategoryController::class, 'store'])
            ->name('categories.store');
        Route::put('categories/{category}', [ProductCategoryController::class, 'update'])
            ->whereNumber('category')
            ->name('categories.update');
        Route::delete('categories/{category}', [ProductCategoryController::class, 'destroy'])
            ->whereNumber('category')
            ->name('categories.destroy');
        Route::post('categories/{category}/restore', [ProductCategoryController::class, 'restore'])
            ->whereNumber('category')
            ->withTrashed()
            ->name('categories.restore');
    });

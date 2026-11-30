<?php

declare(strict_types=1);

use FountainTrade\Catalog\Http\Controllers\ProductCategoryController;
use FountainTrade\Catalog\Http\Controllers\ProductController;
use FountainTrade\Catalog\Http\Controllers\ProductVariantController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'tenant'])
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
    });

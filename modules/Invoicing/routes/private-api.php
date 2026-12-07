<?php

declare(strict_types=1);

use FountainTrade\Invoicing\PrivateApi\Http\Controllers\PrivateApiController;
use FountainTrade\Invoicing\PrivateApi\Http\Middleware\AuthenticatePrivateApi;
use Illuminate\Support\Facades\Route;

$prefix = trim((string) config('invoicing.private_api.prefix'), '/');

Route::middleware(AuthenticatePrivateApi::class)
    ->prefix($prefix)
    ->name('private-api.')
    ->group(function (): void {
        Route::get('self', [PrivateApiController::class, 'self'])->name('self');
        Route::get('invoices', [PrivateApiController::class, 'index'])->name('invoices.index');
        Route::post('invoices', [PrivateApiController::class, 'store'])->name('invoices.store');
        Route::get('invoices/{invoice}', [PrivateApiController::class, 'show'])
            ->whereNumber('invoice')
            ->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [PrivateApiController::class, 'pdf'])
            ->whereNumber('invoice')
            ->name('invoices.pdf');
        Route::post('invoices/{invoice}/issue', [PrivateApiController::class, 'issue'])
            ->whereNumber('invoice')
            ->name('invoices.issue');
        Route::any('{path?}', [PrivateApiController::class, 'fallback'])
            ->where('path', '.*')
            ->name('fallback');
    });

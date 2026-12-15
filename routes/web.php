<?php

declare(strict_types=1);

use App\Http\Controllers\ConsentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardDataController;
use App\Http\Controllers\LegalDocumentController;
use App\Http\Controllers\LocaleController;
use App\Http\Middleware\SetPublicLocale;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::post('locale', [LocaleController::class, 'update'])
    ->middleware('throttle:locale')
    ->name('locale.update');

Route::post('consent', [ConsentController::class, 'store'])
    ->middleware('throttle:consent')
    ->name('consent.store');

Route::get('terms', [LegalDocumentController::class, 'terms'])->name('terms');

Route::get('privacy', [LegalDocumentController::class, 'privacy'])->name('privacy');

Route::get('cookies', [LegalDocumentController::class, 'cookies'])->name('cookies');

Route::get('dpa', [LegalDocumentController::class, 'dpa'])->name('dpa');

Route::prefix('{locale}')
    ->whereIn('locale', array_keys(config('locales.supported', [])))
    ->middleware(SetPublicLocale::class)
    ->name('localized.')
    ->group(function (): void {
        Route::inertia('/', 'Welcome')->name('home');

        Route::get('terms', [LegalDocumentController::class, 'terms'])->name('terms');

        Route::get('privacy', [LegalDocumentController::class, 'privacy'])->name('privacy');

        Route::get('cookies', [LegalDocumentController::class, 'cookies'])->name('cookies');

        Route::get('dpa', [LegalDocumentController::class, 'dpa'])->name('dpa');
    });

Route::redirect('dashboard', '/app');

Route::middleware(['auth', 'verified', 'tenant'])
    ->prefix('app')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::prefix('dashboard')
            ->name('dashboard.')
            ->controller(DashboardDataController::class)
            ->group(function (): void {
                Route::get('summary', 'summary')->name('summary');
                Route::get('series', 'series')->middleware('heavy')->name('series');
                Route::get('low-stock', 'lowStock')->name('low-stock');
                Route::get('recent-sales', 'recentSales')->name('recent-sales');
                Route::get('open-purchasing', 'openPurchasing')->name('open-purchasing');
            });
    });

require __DIR__.'/admin.php';
require __DIR__.'/settings.php';

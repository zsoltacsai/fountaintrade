<?php

declare(strict_types=1);

use App\Http\Controllers\ConsentController;
use App\Http\Controllers\DashboardController;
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

Route::get('terms', [LegalDocumentController::class, 'show'])
    ->defaults('document', 'terms')
    ->name('terms');

Route::get('privacy', [LegalDocumentController::class, 'show'])
    ->defaults('document', 'privacy')
    ->name('privacy');

Route::get('dpa', [LegalDocumentController::class, 'show'])
    ->defaults('document', 'dpa')
    ->name('dpa');

Route::prefix('{locale}')
    ->whereIn('locale', array_keys(config('locales.supported', [])))
    ->middleware(SetPublicLocale::class)
    ->name('localized.')
    ->group(function (): void {
        Route::inertia('/', 'Welcome')->name('home');

        Route::get('terms', [LegalDocumentController::class, 'show'])
            ->defaults('document', 'terms')
            ->name('terms');

        Route::get('privacy', [LegalDocumentController::class, 'show'])
            ->defaults('document', 'privacy')
            ->name('privacy');

        Route::get('dpa', [LegalDocumentController::class, 'show'])
            ->defaults('document', 'dpa')
            ->name('dpa');
    });

Route::redirect('dashboard', '/app');

Route::middleware(['auth', 'verified', 'tenant'])
    ->prefix('app')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
    });

require __DIR__.'/admin.php';
require __DIR__.'/settings.php';

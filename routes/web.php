<?php

declare(strict_types=1);

use App\Http\Controllers\ConsentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::post('locale', [LocaleController::class, 'update'])
    ->middleware('throttle:locale')
    ->name('locale.update');

Route::post('consent', [ConsentController::class, 'store'])
    ->middleware('throttle:consent')
    ->name('consent.store');

Route::inertia('privacy', 'Privacy')->name('privacy');

Route::redirect('dashboard', '/app');

Route::middleware(['auth', 'verified', 'tenant'])
    ->prefix('app')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
    });

require __DIR__.'/settings.php';

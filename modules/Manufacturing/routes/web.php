<?php

declare(strict_types=1);

use FountainTrade\Manufacturing\Http\Controllers\HelpController;
use FountainTrade\Manufacturing\Http\Controllers\OverviewController;
use FountainTrade\Manufacturing\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'feature:manufacturing.boms', 'auth', 'verified', 'tenant', 'entitlement:manufacturing'])
    ->prefix('app/manufacturing')
    ->name('manufacturing.')
    ->group(function (): void {
        Route::get('/', [OverviewController::class, 'show'])
            ->name('index');
        Route::get('settings', [SettingsController::class, 'edit'])
            ->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])
            ->name('settings.update');
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
    });

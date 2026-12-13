<?php

declare(strict_types=1);

use FountainTrade\Channels\Http\Controllers\HelpController;
use FountainTrade\Channels\Http\Controllers\OverviewController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'feature:channels.connections', 'auth', 'verified', 'tenant', 'entitlement:channels'])
    ->prefix('app/channels')
    ->name('channels.')
    ->group(function (): void {
        Route::get('/', [OverviewController::class, 'show'])
            ->name('index');
        Route::get('help', [HelpController::class, 'show'])
            ->name('help');
    });

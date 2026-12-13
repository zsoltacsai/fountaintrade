<?php

declare(strict_types=1);

use FountainTrade\Channels\Http\Controllers\ConnectionController;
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
        Route::get('connections', [ConnectionController::class, 'index'])
            ->name('connections.index');
        Route::get('connections/create', [ConnectionController::class, 'create'])
            ->name('connections.create');
        Route::post('connections', [ConnectionController::class, 'store'])
            ->middleware('password.confirm')
            ->name('connections.store');
        Route::get('connections/{connection}', [ConnectionController::class, 'show'])
            ->whereNumber('connection')
            ->name('connections.show');
        Route::post('connections/{connection}/pair', [ConnectionController::class, 'pair'])
            ->whereNumber('connection')
            ->middleware('password.confirm')
            ->name('connections.pair');
        Route::post('connections/{connection}/verify', [ConnectionController::class, 'verify'])
            ->whereNumber('connection')
            ->name('connections.verify');
        Route::post('connections/{connection}/confirm', [ConnectionController::class, 'confirm'])
            ->whereNumber('connection')
            ->middleware('password.confirm')
            ->name('connections.confirm');
        Route::post('connections/{connection}/pause', [ConnectionController::class, 'pause'])
            ->whereNumber('connection')
            ->name('connections.pause');
        Route::post('connections/{connection}/resume', [ConnectionController::class, 'resume'])
            ->whereNumber('connection')
            ->name('connections.resume');
        Route::post('connections/{connection}/revoke', [ConnectionController::class, 'revoke'])
            ->whereNumber('connection')
            ->middleware('password.confirm')
            ->name('connections.revoke');
    });

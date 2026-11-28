<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'feature:pos.sale-sound'])
    ->prefix('app/pos')
    ->name('pos.')
    ->group(function (): void {
        Route::get('settings/sale-sound', fn (): array => ['pos.sale_sound.enabled' => false])->name('settings.sale-sound');
        Route::put('settings/sale-sound', fn (): array => ['saved' => true])->name('settings.sale-sound.update');
    });

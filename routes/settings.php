<?php

declare(strict_types=1);

use App\Http\Controllers\Settings\AccountDataController;
use App\Http\Controllers\Settings\ConsentSettingsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::redirect('settings', '/app/settings/profile');
Route::redirect('settings/profile', '/app/settings/profile');
Route::redirect('settings/security', '/app/settings/security');
Route::redirect('settings/appearance', '/app/settings/appearance');

Route::middleware(['auth'])
    ->prefix('app')
    ->group(function (): void {
        Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('settings/privacy', [ConsentSettingsController::class, 'edit'])->name('consent.edit');
        Route::get('settings/privacy/export', [AccountDataController::class, 'export'])->name('account-data.export');
    });

Route::middleware(['auth', 'verified'])
    ->prefix('app')
    ->group(function (): void {
        Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

        Route::get('settings/security', [SecurityController::class, 'edit'])
            ->middleware(RequirePassword::class)
            ->name('security.edit');

        Route::put('settings/password', [SecurityController::class, 'update'])
            ->middleware('throttle:6,1')
            ->name('user-password.update');

        Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
    });

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');

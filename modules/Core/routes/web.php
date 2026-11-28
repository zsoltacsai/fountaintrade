<?php

declare(strict_types=1);

use FountainTrade\Core\Http\Controllers\AcceptTenantInvitationController;
use FountainTrade\Core\Http\Controllers\TenantInvitationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'feature:core.invitations', 'auth', 'verified'])
    ->prefix('app')
    ->name('core.')
    ->group(function (): void {
        Route::get('invitations', [TenantInvitationController::class, 'index'])
            ->name('invitations.index');
        Route::post('invitations', [TenantInvitationController::class, 'store'])
            ->middleware('throttle:invitation-send')
            ->name('invitations.store');
        Route::delete('invitations/{invitation}', [TenantInvitationController::class, 'destroy'])
            ->name('invitations.destroy');
    });

Route::middleware(['web'])
    ->group(function (): void {
        Route::get('invitations/{token}', [AcceptTenantInvitationController::class, 'show'])
            ->name('invitations.show');
        Route::post('invitations/{token}/accept', [AcceptTenantInvitationController::class, 'store'])
            ->middleware('throttle:invitation-accept')
            ->name('invitations.accept');
    });

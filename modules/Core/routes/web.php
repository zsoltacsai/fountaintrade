<?php

declare(strict_types=1);

use FountainTrade\Core\Http\Controllers\AcceptTenantInvitationController;
use FountainTrade\Core\Http\Controllers\TenantInvitationController;
use FountainTrade\Core\Http\Controllers\TenantMemberController;
use FountainTrade\Core\Http\Controllers\TenantRoleController;
use FountainTrade\Core\Http\Controllers\TenantSettingsController;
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

Route::middleware(['web', 'feature:core.members', 'auth', 'verified'])
    ->prefix('app')
    ->name('core.')
    ->group(function (): void {
        Route::get('members', [TenantMemberController::class, 'index'])
            ->name('members.index');
        Route::put('members/{member}/role', [TenantMemberController::class, 'updateRole'])
            ->whereNumber('member')
            ->name('members.role.update');
        Route::delete('members/{member}', [TenantMemberController::class, 'destroy'])
            ->whereNumber('member')
            ->name('members.destroy');
        Route::post('members/{member}/ownership', [TenantMemberController::class, 'transferOwnership'])
            ->whereNumber('member')
            ->middleware('password.confirm')
            ->name('members.ownership.store');

        Route::get('roles', [TenantRoleController::class, 'index'])
            ->name('roles.index');
        Route::post('roles', [TenantRoleController::class, 'store'])
            ->name('roles.store');
        Route::put('roles/{role}', [TenantRoleController::class, 'update'])
            ->whereNumber('role')
            ->name('roles.update');
        Route::delete('roles/{role}', [TenantRoleController::class, 'destroy'])
            ->whereNumber('role')
            ->name('roles.destroy');
    });

Route::middleware(['web', 'feature:core.tenant-settings', 'auth', 'verified'])
    ->prefix('app')
    ->name('core.')
    ->group(function (): void {
        Route::get('settings/tenant', [TenantSettingsController::class, 'show'])
            ->name('tenant-settings.show');
        Route::patch('settings/tenant', [TenantSettingsController::class, 'update'])
            ->name('tenant-settings.update');
    });

Route::middleware(['web'])
    ->group(function (): void {
        Route::get('invitations/{token}', [AcceptTenantInvitationController::class, 'show'])
            ->name('invitations.show');
        Route::post('invitations/{token}/accept', [AcceptTenantInvitationController::class, 'store'])
            ->middleware('throttle:invitation-accept')
            ->name('invitations.accept');
    });

<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\TenantController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'platform', 'platform.2fa'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');
        Route::get('tenants/{tenant}', [TenantController::class, 'show'])
            ->whereNumber('tenant')
            ->name('tenants.show');
        Route::patch('tenants/{tenant}/status', [TenantController::class, 'updateStatus'])
            ->whereNumber('tenant')
            ->name('tenants.status');
        Route::patch('tenants/{tenant}/plan', [TenantController::class, 'updatePlan'])
            ->whereNumber('tenant')
            ->name('tenants.plan');
        Route::put('tenants/{tenant}/modules', [TenantController::class, 'updateModules'])
            ->whereNumber('tenant')
            ->name('tenants.modules');
        Route::delete('tenants/{tenant}/modules', [TenantController::class, 'resetModules'])
            ->whereNumber('tenant')
            ->name('tenants.modules.reset');

        Route::get('plans', PlanController::class)->name('plans.index');
        Route::get('system', SystemController::class)->name('system');
    });

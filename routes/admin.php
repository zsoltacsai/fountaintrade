<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\IntegrationAccessController;
use App\Http\Controllers\Admin\ModuleController;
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
        Route::get('modules', ModuleController::class)->name('modules.index');
        Route::get('system', SystemController::class)->name('system');
    });

Route::middleware(['platform.concealed', 'platform.2fa'])
    ->prefix('admin/integrations')
    ->name('admin.integrations.')
    ->group(function (): void {
        Route::get('/', [IntegrationAccessController::class, 'index'])->name('index');
        Route::post('grants', [IntegrationAccessController::class, 'store'])->name('grants.store');
        Route::get('grants/{grant}', [IntegrationAccessController::class, 'show'])
            ->whereNumber('grant')
            ->name('show');
        Route::post('grants/{grant}/revoke', [IntegrationAccessController::class, 'revoke'])
            ->whereNumber('grant')
            ->name('grants.revoke');
        Route::post('grants/{grant}/tokens', [IntegrationAccessController::class, 'storeToken'])
            ->whereNumber('grant')
            ->name('tokens.store');
        Route::post('tokens/{token}/rotate', [IntegrationAccessController::class, 'rotateToken'])
            ->whereNumber('token')
            ->name('tokens.rotate');
        Route::post('tokens/{token}/revoke', [IntegrationAccessController::class, 'revokeToken'])
            ->whereNumber('token')
            ->name('tokens.revoke');
    });

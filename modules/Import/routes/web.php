<?php

declare(strict_types=1);

use FountainTrade\Import\Http\Controllers\ImportController;
use FountainTrade\Import\Http\Controllers\ImportTemplateController;
use FountainTrade\Import\Http\Controllers\MigrationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'import.available', 'auth', 'verified', 'tenant'])
    ->prefix('app/import')
    ->name('import.')
    ->group(function (): void {
        Route::get('/', [ImportController::class, 'index'])->name('index');
        Route::post('runs', [ImportController::class, 'store'])
            ->middleware('throttle:import-upload')
            ->name('runs.store');
        Route::get('runs/{run}', [ImportController::class, 'show'])
            ->whereNumber('run')
            ->name('runs.show');
        Route::put('runs/{run}/mapping', [ImportController::class, 'updateMapping'])
            ->whereNumber('run')
            ->name('runs.mapping.update');
        Route::post('runs/{run}/validate', [ImportController::class, 'validateRun'])
            ->whereNumber('run')
            ->middleware('throttle:import-process')
            ->name('runs.validate');
        Route::post('runs/{run}/dry-run', [ImportController::class, 'dryRun'])
            ->whereNumber('run')
            ->middleware('throttle:import-process')
            ->name('runs.dry-run');
        Route::post('runs/{run}/start', [ImportController::class, 'start'])
            ->whereNumber('run')
            ->middleware('throttle:import-start')
            ->name('runs.start');
        Route::post('runs/{run}/cancel', [ImportController::class, 'cancel'])
            ->whereNumber('run')
            ->name('runs.cancel');
        Route::post('runs/{run}/resume', [ImportController::class, 'resume'])
            ->whereNumber('run')
            ->middleware('throttle:import-process')
            ->name('runs.resume');
        Route::get('runs/{run}/errors.csv', [ImportController::class, 'errors'])
            ->whereNumber('run')
            ->middleware('throttle:import-download')
            ->name('runs.errors');
        Route::post('runs/{run}/revert', [ImportController::class, 'revert'])
            ->whereNumber('run')
            ->middleware('throttle:import-process')
            ->name('runs.revert');
        Route::get('runs/{run}/revert-report.csv', [ImportController::class, 'revertReport'])
            ->whereNumber('run')
            ->middleware('throttle:import-download')
            ->name('runs.revert-report');
        Route::delete('runs/{run}/file', [ImportController::class, 'destroyFile'])
            ->whereNumber('run')
            ->name('runs.file.destroy');
        Route::get('templates', [ImportTemplateController::class, 'index'])->name('templates.index');
        Route::post('templates', [ImportTemplateController::class, 'store'])
            ->middleware('throttle:import-process')
            ->name('templates.store');
        Route::delete('templates/{template}', [ImportTemplateController::class, 'destroy'])
            ->whereNumber('template')
            ->name('templates.destroy');
        Route::get('migration', [MigrationController::class, 'index'])->name('migration.index');
        Route::get('migration/report.csv', [MigrationController::class, 'report'])
            ->middleware('throttle:import-download')
            ->name('migration.report');
        Route::get('{target}/sample.csv', [ImportController::class, 'sample'])
            ->where('target', '[a-z_]+')
            ->middleware('throttle:import-download')
            ->name('sample');
    });

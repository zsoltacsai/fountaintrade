<?php

declare(strict_types=1);

use FountainTrade\Ai\Http\Controllers\ActionProposalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'feature:ai.actions', 'auth', 'verified', 'tenant', 'entitlement:ai'])
    ->prefix('app/ai/actions')
    ->name('ai.actions.')
    ->group(function (): void {
        Route::get('/', [ActionProposalController::class, 'index'])
            ->name('index');
        Route::post('{proposal}/approve', [ActionProposalController::class, 'approve'])
            ->whereNumber('proposal')
            ->middleware('throttle:30,1')
            ->name('approve');
        Route::post('{proposal}/reject', [ActionProposalController::class, 'reject'])
            ->whereNumber('proposal')
            ->middleware('throttle:30,1')
            ->name('reject');
    });

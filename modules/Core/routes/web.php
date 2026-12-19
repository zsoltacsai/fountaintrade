<?php

declare(strict_types=1);

use FountainTrade\Core\Contracts\Legal\TenantPrivacyTemplates;
use FountainTrade\Core\Http\Controllers\AcceptTenantInvitationController;
use FountainTrade\Core\Http\Controllers\AuditLogController;
use FountainTrade\Core\Http\Controllers\DataProcessingAgreementController;
use FountainTrade\Core\Http\Controllers\DefaultCountryController;
use FountainTrade\Core\Http\Controllers\NotificationController;
use FountainTrade\Core\Http\Controllers\OnboardingController;
use FountainTrade\Core\Http\Controllers\PrivacyRegimeController;
use FountainTrade\Core\Http\Controllers\PrivacyRequestController;
use FountainTrade\Core\Http\Controllers\PrivacyTemplateController;
use FountainTrade\Core\Http\Controllers\TaxpayerLookupController;
use FountainTrade\Core\Http\Controllers\TenantInvitationController;
use FountainTrade\Core\Http\Controllers\TenantLifecycleController;
use FountainTrade\Core\Http\Controllers\TenantMemberController;
use FountainTrade\Core\Http\Controllers\TenantRoleController;
use FountainTrade\Core\Http\Controllers\TenantSelectionController;
use FountainTrade\Core\Http\Controllers\TenantSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified'])
    ->prefix('app')
    ->name('core.')
    ->group(function (): void {
        Route::get('tenants', [TenantSelectionController::class, 'index'])
            ->name('tenants.index');
        Route::post('tenants/{tenant}/switch', [TenantSelectionController::class, 'store'])
            ->whereNumber('tenant')
            ->middleware('throttle:tenant-switch')
            ->name('tenants.switch');
    });

Route::middleware(['web', 'feature:core.invitations', 'auth', 'verified', 'tenant'])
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

Route::middleware(['web', 'feature:core.members', 'auth', 'verified', 'tenant'])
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
        Route::post('members/{member}/two-factor/reset', [TenantMemberController::class, 'resetTwoFactor'])
            ->whereNumber('member')
            ->middleware('password.confirm')
            ->name('members.two-factor.reset');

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

Route::middleware(['web', 'feature:core.audit-log', 'auth', 'verified', 'tenant'])
    ->prefix('app')
    ->name('core.')
    ->group(function (): void {
        Route::get('audit', [AuditLogController::class, 'index'])
            ->name('audit.index');
    });

Route::middleware(['web', 'feature:core.notifications', 'auth', 'verified', 'tenant'])
    ->prefix('app')
    ->name('core.')
    ->group(function (): void {
        Route::get('notifications', [NotificationController::class, 'index'])
            ->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])
            ->name('notifications.read-all');
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead'])
            ->name('notifications.read');
    });

Route::middleware(['web', 'feature:core.default-country', 'auth', 'verified', 'tenant'])
    ->prefix('app')
    ->name('core.')
    ->group(function (): void {
        Route::get('settings/default-country', [DefaultCountryController::class, 'show'])
            ->name('default-country.show');
        Route::patch('settings/default-country', [DefaultCountryController::class, 'update'])
            ->name('default-country.update');
    });

Route::middleware(['web', 'feature:core.onboarding', 'auth', 'verified', 'tenant'])
    ->prefix('app')
    ->name('core.onboarding.')
    ->group(function (): void {
        Route::get('setup', [OnboardingController::class, 'index'])->name('index');
        Route::post('setup/steps/{step}', [OnboardingController::class, 'apply'])
            ->where('step', '[a-z0-9-]+')
            ->name('apply');
        Route::post('setup/steps/{step}/skip', [OnboardingController::class, 'skip'])
            ->where('step', '[a-z0-9-]+')
            ->name('skip');
        Route::post('setup/dismiss', [OnboardingController::class, 'dismiss'])->name('dismiss');
        Route::delete('setup/dismiss', [OnboardingController::class, 'restore'])->name('restore');
    });

Route::middleware(['web', 'feature:core.tenant-settings', 'auth', 'verified', 'tenant'])
    ->prefix('app')
    ->name('core.')
    ->group(function (): void {
        Route::get('settings/tenant', [TenantSettingsController::class, 'show'])
            ->name('tenant-settings.show');
        Route::patch('settings/tenant', [TenantSettingsController::class, 'update'])
            ->name('tenant-settings.update');
        Route::patch('settings/tenant/profile', [TenantSettingsController::class, 'updateProfile'])
            ->name('tenant-settings.profile.update');
        Route::get('settings/tenant/privacy', [PrivacyRegimeController::class, 'show'])
            ->name('tenant-settings.privacy');
        Route::get('settings/tenant/dpa', [DataProcessingAgreementController::class, 'show'])
            ->name('tenant-settings.dpa.show');
        Route::post('settings/tenant/dpa', [DataProcessingAgreementController::class, 'accept'])
            ->name('tenant-settings.dpa.accept');
        Route::get('settings/tenant/dpa/download', [DataProcessingAgreementController::class, 'download'])
            ->name('tenant-settings.dpa.download');
        Route::get('settings/tenant/privacy-templates', [PrivacyTemplateController::class, 'index'])
            ->name('tenant-settings.privacy-templates.index');
        Route::get('settings/tenant/privacy-templates/{template}', [PrivacyTemplateController::class, 'download'])
            ->whereIn('template', TenantPrivacyTemplates::KEYS)
            ->name('tenant-settings.privacy-templates.download');
    });

Route::middleware(['web'])
    ->group(function (): void {
        Route::post('register/taxpayer-lookup', TaxpayerLookupController::class)
            ->middleware(['guest', 'throttle:taxpayer-lookup'])
            ->name('core.registration.taxpayer-lookup');
        Route::get('invitations/{token}', [AcceptTenantInvitationController::class, 'show'])
            ->name('invitations.show');
        Route::post('invitations/{token}/accept', [AcceptTenantInvitationController::class, 'store'])
            ->middleware('throttle:invitation-accept')
            ->name('invitations.accept');
    });

Route::middleware(['web', 'feature:core.privacy-requests', 'auth', 'verified', 'tenant'])
    ->prefix('app/privacy/requests')
    ->name('core.privacy-requests.')
    ->group(function (): void {
        Route::get('/', [PrivacyRequestController::class, 'index'])
            ->name('index');
        Route::post('/', [PrivacyRequestController::class, 'store'])
            ->name('store');
        Route::get('{privacyRequest}/export', [PrivacyRequestController::class, 'export'])
            ->whereNumber('privacyRequest')
            ->name('export');
        Route::post('{privacyRequest}/erase', [PrivacyRequestController::class, 'erase'])
            ->whereNumber('privacyRequest')
            ->name('erase');
        Route::post('{privacyRequest}/complete', [PrivacyRequestController::class, 'complete'])
            ->whereNumber('privacyRequest')
            ->name('complete');
        Route::post('{privacyRequest}/reject', [PrivacyRequestController::class, 'reject'])
            ->whereNumber('privacyRequest')
            ->name('reject');
        Route::post('{privacyRequest}/extend', [PrivacyRequestController::class, 'extend'])
            ->whereNumber('privacyRequest')
            ->name('extend');
        Route::get('{privacyRequest}/response-letters', [PrivacyTemplateController::class, 'requestResponses'])
            ->whereNumber('privacyRequest')
            ->name('response-letters');
    });

Route::middleware(['web', 'feature:core.tenant-lifecycle', 'auth', 'verified', 'tenant'])
    ->prefix('app/privacy/workspace')
    ->name('core.tenant-lifecycle.')
    ->group(function (): void {
        Route::get('/', [TenantLifecycleController::class, 'index'])
            ->name('index');
        Route::post('export', [TenantLifecycleController::class, 'requestExport'])
            ->name('export.request');
        Route::get('export/{lifecycleRequest}', [TenantLifecycleController::class, 'download'])
            ->whereNumber('lifecycleRequest')
            ->name('export.download');
        Route::post('deletion', [TenantLifecycleController::class, 'requestDeletion'])
            ->name('deletion.request');
        Route::delete('deletion', [TenantLifecycleController::class, 'cancelDeletion'])
            ->name('deletion.cancel');
    });

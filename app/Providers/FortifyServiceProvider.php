<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\ConfirmTwoFactor;
use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\DisableTwoFactor;
use App\Actions\Fortify\EnableTwoFactor;
use App\Actions\Fortify\RegenerateRecoveryCodes;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Controllers\TwoFactor\PendingQrCodeController;
use App\Http\Controllers\TwoFactor\PendingSecretKeyController;
use App\Http\Controllers\TwoFactor\RecoveryCodesController;
use App\Http\Controllers\TwoFactor\TwoFactorChallengeController;
use App\Http\Responses\RegisterResponse;
use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\RecoveryCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorQrCodeController;
use Laravel\Fortify\Http\Controllers\TwoFactorSecretKeyController;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(RegisterResponseContract::class, RegisterResponse::class);

        $this->app->bind(EnableTwoFactorAuthentication::class, EnableTwoFactor::class);
        $this->app->bind(ConfirmTwoFactorAuthentication::class, ConfirmTwoFactor::class);
        $this->app->bind(DisableTwoFactorAuthentication::class, DisableTwoFactor::class);
        $this->app->bind(GenerateNewRecoveryCodes::class, RegenerateRecoveryCodes::class);
        $this->app->bind(TwoFactorAuthenticatedSessionController::class, TwoFactorChallengeController::class);
        $this->app->bind(RecoveryCodeController::class, RecoveryCodesController::class);
        $this->app->bind(TwoFactorQrCodeController::class, PendingQrCodeController::class);
        $this->app->bind(TwoFactorSecretKeyController::class, PendingSecretKeyController::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
        $this->app->scoped(CreatesNewUsers::class, CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
            'expiresAt' => $request->user() instanceof User ? $request->user()->registration_expires_at?->toIso8601String() : null,
        ]));

        Fortify::registerView(fn (Request $request) => Inertia::render('auth/Register', app(TenantRegistration::class)->viewData(
            is_string($request->query('ref')) ? $request->query('ref') : null,
        )));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }
}

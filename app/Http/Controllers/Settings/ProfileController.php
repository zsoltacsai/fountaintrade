<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Privacy\AccountDeletionGuard;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequests;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestType;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        if (is_string($request->user()->locale) && $request->user()->locale !== '') {
            $request->session()->put('locale', $request->user()->locale);
            App::setLocale($request->user()->locale);
            Carbon::setLocale($request->user()->locale);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.profile.updated')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request, AccountDeletionGuard $guard, PrivacyRequests $requests): RedirectResponse
    {
        $user = $request->user();

        if ($guard->tenantsWhereSoleOwner($user) !== []) {
            throw ValidationException::withMessages(['account' => __('settings.privacy.delete_blocked')]);
        }

        $privacyRequest = $requests->open(null, PrivacyRequestType::Erasure, 'user', (int) $user->getKey(), 'web', (int) $user->getKey());
        $requests->complete($privacyRequest->id, null, (int) $user->getKey(), ['account_deleted' => true]);

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}

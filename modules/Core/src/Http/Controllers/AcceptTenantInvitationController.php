<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Authorization\RoleLabel;
use FountainTrade\Core\Tenancy\InvitationException;
use FountainTrade\Core\Tenancy\TenantInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use SensitiveParameter;

final readonly class AcceptTenantInvitationController
{
    public function __construct(private TenantInvitationService $invitations) {}

    public function show(Request $request, #[SensitiveParameter] string $token): InertiaResponse|JsonResponse
    {
        try {
            $invitation = $this->invitations->resolvePending($token);
        } catch (InvitationException $exception) {
            abort($exception->statusCode(), __($exception->translationKey()));
        }

        $authenticatedUser = $request->user();

        if ($authenticatedUser instanceof User && Str::lower($authenticatedUser->email) !== Str::lower($invitation->email)) {
            abort(403, __('core::invitations.errors.email_mismatch'));
        }

        $userExists = User::query()
            ->where('email', Str::lower($invitation->email))
            ->exists();

        if ($userExists && ! $authenticatedUser instanceof User) {
            redirect()->setIntendedUrl(route('invitations.show', ['token' => $token]));
        }

        $payload = [
            'email' => $invitation->email,
            'role' => $invitation->role,
            'roleLabel' => RoleLabel::for($invitation->role),
            'tenantName' => $invitation->tenant->name,
            'expiresAt' => $invitation->expires_at->toIso8601String(),
            'userExists' => $userExists,
            'isAuthenticated' => $authenticatedUser instanceof User,
            'legalRequired' => ! $authenticatedUser instanceof User || $this->invitations->requiresLegalAcceptance($authenticatedUser),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('auth/AcceptInvitation', [
            ...$payload,
            'token' => $token,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'legalVersions' => [
                'terms' => $this->legalVersion('terms_version'),
                'privacy' => $this->legalVersion('privacy_version'),
            ],
        ]);
    }

    public function store(Request $request, #[SensitiveParameter] string $token): RedirectResponse|JsonResponse
    {
        try {
            $invitation = $this->invitations->resolvePending($token);
        } catch (InvitationException $exception) {
            abort($exception->statusCode(), __($exception->translationKey()));
        }

        $authenticatedUser = $request->user();

        if ($authenticatedUser instanceof User) {
            try {
                $this->invitations->accept(
                    $token,
                    authenticatedUser: $authenticatedUser,
                    legalAccepted: $request->boolean('terms_accepted') && $request->boolean('privacy_accepted'),
                );
            } catch (InvitationException $exception) {
                abort($exception->statusCode(), __($exception->translationKey()));
            }

            return $this->acceptedResponse($request);
        }

        $userExists = User::query()
            ->where('email', Str::lower($invitation->email))
            ->exists();

        if ($userExists) {
            redirect()->setIntendedUrl(route('invitations.show', ['token' => $token]));

            if ($request->wantsJson() && ! $request->inertia()) {
                return response()->json([
                    'message' => __('core::invitations.errors.authentication_required'),
                ], 401);
            }

            return redirect()->route('login');
        }

        /** @var array{name: string, password: string} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
            'terms_accepted' => ['required', 'accepted'],
            'privacy_accepted' => ['required', 'accepted'],
        ]);

        try {
            $user = $this->invitations->accept(
                token: $token,
                name: $validated['name'],
                password: $validated['password'],
                legalAccepted: true,
            );
        } catch (InvitationException $exception) {
            abort($exception->statusCode(), __($exception->translationKey()));
        }

        Auth::login($user);
        $request->session()->regenerate();

        return $this->acceptedResponse($request);
    }

    private function legalVersion(string $key): string
    {
        $value = config('core_tenancy.legal.'.$key, '2026-11');

        return is_string($value) && $value !== '' ? $value : '2026-11';
    }

    private function acceptedResponse(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['accepted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('core::invitations.accepted')]);

        return redirect()->route('dashboard');
    }
}

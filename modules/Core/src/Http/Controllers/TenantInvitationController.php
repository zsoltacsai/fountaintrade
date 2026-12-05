<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Authorization\RoleLabel;
use FountainTrade\Core\Http\Requests\StoreTenantInvitationRequest;
use FountainTrade\Core\Models\TenantInvitation;
use FountainTrade\Core\Tenancy\InvitationException;
use FountainTrade\Core\Tenancy\TenantInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class TenantInvitationController
{
    public function __construct(private TenantInvitationService $invitations) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('viewAny', TenantInvitation::class);

        $items = TenantInvitation::query()
            ->latest('id')
            ->get()
            ->map(static fn (TenantInvitation $invitation): array => self::serializeInvitation($invitation))
            ->values()
            ->all();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['invitations' => $items]);
        }

        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('core/Invitations', [
            'invitations' => $items,
            'roles' => array_map(
                static fn (string $role): array => ['name' => $role, 'label' => RoleLabel::for($role)],
                $this->invitations->assignableRoles($actor),
            ),
        ]);
    }

    public function store(StoreTenantInvitationRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', TenantInvitation::class);

        /** @var User $actor */
        $actor = $request->user();

        /** @var array{email: string, role: string} $validated */
        $validated = $request->validated();

        $invitation = $this->invitations->create(
            inviter: $actor,
            email: $validated['email'],
            role: $validated['role'],
        );

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'invitation' => self::serializeInvitation($invitation),
            ], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('core::invitations.sent')]);

        return back();
    }

    public function destroy(Request $request, TenantInvitation $invitation): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $invitation);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->invitations->revoke($invitation, $actor);
        } catch (InvitationException $exception) {
            abort($exception->statusCode(), __($exception->translationKey()));
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['revoked' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('core::invitations.revoked')]);

        return back();
    }

    private static function status(TenantInvitation $invitation): string
    {
        return match (true) {
            $invitation->isAccepted() => 'accepted',
            $invitation->isExpired() => 'expired',
            default => 'pending',
        };
    }

    /**
     * @return array<string, int|string|null>
     */
    private static function serializeInvitation(TenantInvitation $invitation): array
    {
        return [
            'id' => $invitation->id,
            'email' => $invitation->email,
            'role' => $invitation->role,
            'role_label' => RoleLabel::for($invitation->role),
            'status' => self::status($invitation),
            'expires_at' => $invitation->expires_at->toIso8601String(),
            'accepted_at' => $invitation->accepted_at?->toIso8601String(),
            'created_at' => $invitation->created_at?->toIso8601String(),
        ];
    }
}

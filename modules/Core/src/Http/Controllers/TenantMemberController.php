<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Authorization\MemberTwoFactorReset;
use FountainTrade\Core\Authorization\RoleAssignmentException;
use FountainTrade\Core\Authorization\RoleLabel;
use FountainTrade\Core\Authorization\TenantRoleManager;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use FountainTrade\Core\Http\Requests\TransferOwnershipRequest;
use FountainTrade\Core\Http\Requests\UpdateMemberRoleRequest;
use FountainTrade\Core\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class TenantMemberController
{
    use ChoosesResponseFormat;

    public function __construct(
        private TenantRoleManager $roles,
        private TenantPermissions $permissions,
        private FeatureFlags $features,
        private PersonalDataAccessLog $accessLog,
        private MemberTwoFactorReset $twoFactorReset,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('core.members.view');

        $members = $this->roles->members();

        $this->accessLog->record(new PersonalDataAccess(
            kind: PersonalDataAccessKind::Listed,
            subjectType: 'core_member',
            subjectId: null,
            count: count($members),
            purpose: 'member_management',
            fields: ['identity', 'contact'],
        ));

        if ($this->wantsJson($request)) {
            return response()->json(['members' => $members]);
        }

        $actor = $this->actor($request);
        $canManage = $this->permissions->allows($actor, 'core.members.manage');
        $isOwner = $this->permissions->hasRole($actor, SystemRole::Owner);
        $users = User::query()->whereIn('id', array_column($members, 'id'))->get()->keyBy('id');

        return Inertia::render('core/Members', [
            'members' => array_map(
                fn (array $member): array => $this->presentMember($member, $actor, $users->get($member['id']), $canManage, $isOwner),
                $members,
            ),
            'roles' => $canManage
                ? $this->roles->assignableRoles($actor)
                    ->map(static fn (Role $role): array => ['name' => $role->name, 'label' => $role->isSystem() ? RoleLabel::for($role->name) : $role->name])
                    ->values()
                    ->all()
                : [],
            'canManage' => $canManage,
            'isOwner' => $isOwner,
            'invitationsEnabled' => $this->features->active('core.invitations'),
        ]);
    }

    public function updateRole(UpdateMemberRoleRequest $request, int $member): JsonResponse|RedirectResponse
    {
        Gate::authorize('core.members.manage');

        /** @var array{role: string} $validated */
        $validated = $request->validated();

        $this->attempt($request, fn () => $this->roles->changeRole($this->actor($request), $this->member($member), $validated['role']));

        if ($this->wantsJson($request)) {
            return response()->json(['member' => $this->attempt($request, fn (): array => $this->roles->member($member))]);
        }

        $this->toast('success', __('core::members.role_updated'));

        return back();
    }

    public function destroy(Request $request, int $member): JsonResponse|RedirectResponse
    {
        Gate::authorize('core.members.manage');

        $this->attempt($request, fn () => $this->roles->removeMember($this->actor($request), $this->member($member)));

        if ($this->wantsJson($request)) {
            return response()->json(['removed' => true]);
        }

        $this->toast('success', __('core::members.removed'));

        return back();
    }

    public function resetTwoFactor(Request $request, int $member): JsonResponse|RedirectResponse
    {
        Gate::authorize('core.members.manage');

        $this->attempt($request, fn () => $this->twoFactorReset->reset($this->actor($request), $this->member($member)));

        if ($this->wantsJson($request)) {
            return response()->json(['reset' => true]);
        }

        $this->toast('success', __('core::members.two_factor_reset'));

        return back();
    }

    public function transferOwnership(TransferOwnershipRequest $request, int $member): JsonResponse|RedirectResponse
    {
        Gate::authorize('core.members.manage');

        /** @var array{actor_role?: string|null} $validated */
        $validated = $request->validated();

        $this->attempt($request, fn () => $this->roles->transferOwnership(
            $this->actor($request),
            $this->member($member),
            $validated['actor_role'] ?? null,
        ));

        if ($this->wantsJson($request)) {
            return response()->json(['member' => $this->attempt($request, fn (): array => $this->roles->member($member))]);
        }

        $this->toast('success', __('core::members.ownership_transferred'));

        return back();
    }

    /**
     * @param  array{id: int, name: string, email: string, status: string, joined_at: string|null, roles: list<string>}  $member
     * @return array{id: int, name: string, email: string, status: string, joined_at: string|null, roles: list<string>, role_labels: list<string>, is_self: bool, is_owner: bool, can_change_role: bool, can_remove: bool, can_transfer_ownership: bool, two_factor_enabled: bool, can_reset_two_factor: bool}
     */
    private function presentMember(array $member, User $actor, ?User $user, bool $canManage, bool $actorIsOwner): array
    {
        $isSelf = $member['id'] === $actor->id;
        $isOwner = in_array(SystemRole::Owner->value, $member['roles'], true);
        $manageable = $canManage && ! $isSelf && $user instanceof User && $this->roles->canManage($actor, $user);

        return [
            ...$member,
            'role_labels' => array_map(static fn (string $role): string => in_array($role, SystemRole::names(), true) ? RoleLabel::for($role) : $role, $member['roles']),
            'is_self' => $isSelf,
            'is_owner' => $isOwner,
            'can_change_role' => $manageable,
            'can_remove' => $manageable,
            'can_transfer_ownership' => $canManage && $actorIsOwner && ! $isSelf && ! $isOwner,
            'two_factor_enabled' => $user instanceof User && $user->hasEnabledTwoFactorAuthentication(),
            'can_reset_two_factor' => $canManage && $user instanceof User && $this->twoFactorReset->canReset($actor, $user),
        ];
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function member(int $member): User
    {
        $user = User::query()->find($member);
        abort_unless($user instanceof User, 404);

        return $user;
    }

    /**
     * @template TResult
     *
     * @param  callable(): TResult  $operation
     * @return TResult
     */
    private function attempt(Request $request, callable $operation): mixed
    {
        try {
            return $operation();
        } catch (RoleAssignmentException $exception) {
            $this->rejectWith($request, $exception->statusCode(), __($exception->translationKey()));
        }
    }
}

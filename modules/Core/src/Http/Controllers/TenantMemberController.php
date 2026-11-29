<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Authorization\RoleAssignmentException;
use FountainTrade\Core\Authorization\TenantRoleManager;
use FountainTrade\Core\Http\Requests\TransferOwnershipRequest;
use FountainTrade\Core\Http\Requests\UpdateMemberRoleRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class TenantMemberController
{
    public function __construct(private TenantRoleManager $roles) {}

    public function index(): JsonResponse
    {
        Gate::authorize('core.members.view');

        return response()->json(['members' => $this->roles->members()]);
    }

    public function updateRole(UpdateMemberRoleRequest $request, int $member): JsonResponse
    {
        Gate::authorize('core.members.manage');

        /** @var array{role: string} $validated */
        $validated = $request->validated();

        $this->attempt(fn () => $this->roles->changeRole($this->actor($request), $this->member($member), $validated['role']));

        return response()->json(['member' => $this->attempt(fn (): array => $this->roles->member($member))]);
    }

    public function destroy(Request $request, int $member): JsonResponse
    {
        Gate::authorize('core.members.manage');

        $this->attempt(fn () => $this->roles->removeMember($this->actor($request), $this->member($member)));

        return response()->json(['removed' => true]);
    }

    public function transferOwnership(TransferOwnershipRequest $request, int $member): JsonResponse
    {
        Gate::authorize('core.members.manage');

        /** @var array{actor_role?: string|null} $validated */
        $validated = $request->validated();

        $this->attempt(fn () => $this->roles->transferOwnership(
            $this->actor($request),
            $this->member($member),
            $validated['actor_role'] ?? null,
        ));

        return response()->json(['member' => $this->attempt(fn (): array => $this->roles->member($member))]);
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
    private function attempt(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (RoleAssignmentException $exception) {
            abort($exception->statusCode(), __($exception->translationKey()));
        }
    }
}

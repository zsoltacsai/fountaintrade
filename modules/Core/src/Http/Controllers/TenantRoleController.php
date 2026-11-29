<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Authorization\RoleAssignmentException;
use FountainTrade\Core\Authorization\TenantRoleManager;
use FountainTrade\Core\Http\Requests\SaveCustomRoleRequest;
use FountainTrade\Core\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class TenantRoleController
{
    public function __construct(
        private TenantRoleManager $roles,
        private CustomRoleService $customRoles,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('core.roles.view');

        $actor = $this->actor($request);

        return response()->json([
            'roles' => $this->roles->visibleRoles()
                ->map(fn (Role $role): array => $this->serialize($role, $actor))
                ->values()
                ->all(),
        ]);
    }

    public function store(SaveCustomRoleRequest $request): JsonResponse
    {
        Gate::authorize('core.roles.manage');

        $actor = $this->actor($request);

        /** @var array{name: string, permissions: list<string>} $validated */
        $validated = $request->validated();

        $role = $this->attempt(fn (): Role => $this->customRoles->create($actor, $validated['name'], $validated['permissions']));

        return response()->json(['role' => $this->serialize($role, $actor)], 201);
    }

    public function update(SaveCustomRoleRequest $request, int $role): JsonResponse
    {
        Gate::authorize('core.roles.manage');

        $actor = $this->actor($request);

        /** @var array{name: string, permissions: list<string>} $validated */
        $validated = $request->validated();

        $updated = $this->attempt(fn (): Role => $this->customRoles->update(
            $actor,
            $this->customRoles->find($role),
            $validated['name'],
            $validated['permissions'],
        ));

        return response()->json(['role' => $this->serialize($updated, $actor)]);
    }

    public function destroy(Request $request, int $role): JsonResponse
    {
        Gate::authorize('core.roles.manage');

        $actor = $this->actor($request);

        $this->attempt(function () use ($actor, $role): bool {
            $this->customRoles->delete($actor, $this->customRoles->find($role));

            return true;
        });

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array{id: int, name: string, system: bool, permissions: list<string>, assignable: bool}
     */
    private function serialize(Role $role, User $actor): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'system' => $role->isSystem(),
            'permissions' => $role->permissionNames(),
            'assignable' => $this->roles->canAssign($actor, $role),
        ];
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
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

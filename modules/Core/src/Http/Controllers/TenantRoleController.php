<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Authorization\PermissionPresenter;
use FountainTrade\Core\Authorization\RoleAssignmentException;
use FountainTrade\Core\Authorization\RoleLabel;
use FountainTrade\Core\Authorization\TenantRoleManager;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use FountainTrade\Core\Http\Requests\SaveCustomRoleRequest;
use FountainTrade\Core\Models\Role;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class TenantRoleController
{
    use ChoosesResponseFormat;

    public function __construct(
        private TenantRoleManager $roles,
        private CustomRoleService $customRoles,
        private PermissionPresenter $presenter,
        private ConnectionInterface $database,
        private TenantContext $tenantContext,
        private TenantPermissions $permissions,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('core.roles.view');

        $actor = $this->actor($request);
        $memberCounts = $this->memberCounts();

        $items = $this->roles->visibleRoles()
            ->map(fn (Role $role): array => $this->serialize($role, $actor, $memberCounts[$role->id] ?? 0))
            ->values()
            ->all();

        if ($this->wantsJson($request)) {
            return response()->json(['roles' => $items]);
        }

        return Inertia::render('core/Roles', [
            'roles' => $items,
            'permissionGroups' => $this->presenter->groupsFor($actor),
            'canManage' => $this->permissions->allows($actor, 'core.roles.manage'),
            'customRolesEnabled' => $this->customRoles->isEntitled(),
        ]);
    }

    public function store(SaveCustomRoleRequest $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('core.roles.manage');

        $actor = $this->actor($request);

        /** @var array{name: string, permissions: list<string>} $validated */
        $validated = $request->validated();

        $role = $this->attempt($request, fn (): Role => $this->customRoles->create($actor, $validated['name'], $validated['permissions']));

        if ($this->wantsJson($request)) {
            return response()->json(['role' => $this->serialize($role, $actor, 0)], 201);
        }

        $this->toast('success', __('core::roles.created'));

        return back();
    }

    public function update(SaveCustomRoleRequest $request, int $role): JsonResponse|RedirectResponse
    {
        Gate::authorize('core.roles.manage');

        $actor = $this->actor($request);

        /** @var array{name: string, permissions: list<string>} $validated */
        $validated = $request->validated();

        $updated = $this->attempt($request, fn (): Role => $this->customRoles->update(
            $actor,
            $this->customRoles->find($role),
            $validated['name'],
            $validated['permissions'],
        ));

        if ($this->wantsJson($request)) {
            return response()->json(['role' => $this->serialize($updated, $actor, $this->memberCounts()[$updated->id] ?? 0)]);
        }

        $this->toast('success', __('core::roles.updated'));

        return back();
    }

    public function destroy(Request $request, int $role): JsonResponse|RedirectResponse
    {
        Gate::authorize('core.roles.manage');

        $actor = $this->actor($request);

        $this->attempt($request, function () use ($actor, $role): bool {
            $this->customRoles->delete($actor, $this->customRoles->find($role));

            return true;
        });

        if ($this->wantsJson($request)) {
            return response()->json(['deleted' => true]);
        }

        $this->toast('success', __('core::roles.deleted'));

        return back();
    }

    /**
     * @return array{id: int, name: string, label: string, system: bool, permissions: list<string>, assignable: bool, members_count: int}
     */
    private function serialize(Role $role, User $actor, int $membersCount): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'label' => $role->isSystem() ? RoleLabel::for($role->name) : $role->name,
            'system' => $role->isSystem(),
            'permissions' => $role->permissionNames(),
            'assignable' => $this->roles->canAssign($actor, $role),
            'members_count' => $membersCount,
        ];
    }

    /**
     * @return array<int, int>
     */
    private function memberCounts(): array
    {
        $counts = [];

        $rows = $this->database->table('core_model_has_roles')
            ->join('core_tenant_user', static function ($join): void {
                $join->on('core_tenant_user.user_id', '=', 'core_model_has_roles.model_id')
                    ->on('core_tenant_user.tenant_id', '=', 'core_model_has_roles.tenant_id');
            })
            ->where('core_model_has_roles.tenant_id', $this->tenantContext->currentTenantId())
            ->selectRaw('core_model_has_roles.role_id as role_id, count(*) as aggregate')
            ->groupBy('core_model_has_roles.role_id')
            ->get();

        foreach ($rows as $row) {
            $counts[(int) $row->role_id] = (int) $row->aggregate;
        }

        return $counts;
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
    private function attempt(Request $request, callable $operation): mixed
    {
        try {
            return $operation();
        } catch (RoleAssignmentException $exception) {
            $this->rejectWith($request, $exception->statusCode(), __($exception->translationKey()));
        }
    }
}

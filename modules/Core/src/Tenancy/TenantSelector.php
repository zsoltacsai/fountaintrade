<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Events\TenantSwitched;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantUser;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final readonly class TenantSelector
{
    public const string SESSION_KEY = 'core.tenant';

    public const string HEADER = 'X-Tenant-Selection';

    public const string LAST_SELECTED_ATTRIBUTE = 'membership_last_selected_at';

    private const string CURRENT_ATTRIBUTE = 'core.tenant.current';

    private const string LOST_ATTRIBUTE = 'core.tenant.lost';

    public function __construct(
        private Container $container,
        private Dispatcher $events,
    ) {}

    /**
     * @return Collection<int, Tenant>
     */
    public function selectableTenants(User $user, ?int $limit = null): Collection
    {
        $query = $this->selectable($user)
            ->orderByDesc('core_tenant_user.last_selected_at')
            ->orderBy('tenants.name')
            ->orderBy('tenants.id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    public function selectableTenant(User $user, int $tenantId): ?Tenant
    {
        return $this->selectable($user)->where('tenants.id', $tenantId)->first();
    }

    public function resolve(Request $request): ?Tenant
    {
        $context = $this->container->make(ManagesTenantContext::class);
        $context->clear();
        $request->attributes->remove(self::CURRENT_ATTRIBUTE);

        $user = $request->user();

        if (! $user instanceof User || ! $request->hasSession()) {
            return null;
        }

        $storedTenantId = $this->storedTenantId($request);

        if ($storedTenantId !== null) {
            $tenant = $this->selectableTenant($user, $storedTenantId);

            if ($tenant instanceof Tenant) {
                return $this->activate($request, $tenant);
            }

            $request->session()->forget(self::SESSION_KEY);
            $request->attributes->set(self::LOST_ATTRIBUTE, true);
        }

        $candidates = $this->selectableTenants($user, 2);

        if ($candidates->count() === 1) {
            $tenant = $candidates->firstOrFail();
            $this->store($request, $user, $tenant, $storedTenantId, automatic: true);

            return $tenant;
        }

        return null;
    }

    public function select(Request $request, User $user, Tenant $tenant): void
    {
        $previousTenantId = $this->storedTenantId($request);

        $request->session()->regenerate();
        $request->session()->regenerateToken();

        $this->store($request, $user, $tenant, $previousTenantId, automatic: false);
    }

    public function current(Request $request): ?Tenant
    {
        $tenant = $request->attributes->get(self::CURRENT_ATTRIBUTE);

        return $tenant instanceof Tenant ? $tenant : null;
    }

    public function selectionKey(Request $request): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }

        $stored = $request->session()->get(self::SESSION_KEY);
        $key = is_array($stored) ? ($stored['key'] ?? null) : null;

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function selectionWasLost(Request $request): bool
    {
        return $request->attributes->get(self::LOST_ATTRIBUTE) === true;
    }

    public function forget(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
    }

    /**
     * @return array{current: array{id: int, name: string}|null, selection: string|null, tenants: list<array{id: int, name: string, current: bool}>}
     */
    public function sharedProps(Request $request): array
    {
        $user = $request->user();
        $current = $this->current($request);

        if (! $user instanceof User) {
            return ['current' => null, 'selection' => null, 'tenants' => []];
        }

        return [
            'current' => $current === null ? null : ['id' => $current->id, 'name' => $current->name],
            'selection' => $current === null ? null : $this->selectionKey($request),
            'tenants' => array_values($this->selectableTenants($user)
                ->map(static fn (Tenant $tenant): array => [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'current' => $current !== null && $tenant->id === $current->id,
                ])
                ->all()),
        ];
    }

    private function store(Request $request, User $user, Tenant $tenant, ?int $previousTenantId, bool $automatic): void
    {
        $request->session()->put(self::SESSION_KEY, [
            'tenant_id' => $tenant->id,
            'key' => Str::random(40),
        ]);

        TenantUser::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->update(['last_selected_at' => now()]);

        $this->activate($request, $tenant);
        $this->container->make(TenantPermissions::class)->forget();

        $this->events->dispatch(new TenantSwitched(
            tenantId: $tenant->id,
            userId: $user->id,
            previousTenantId: $previousTenantId,
            automatic: $automatic,
            occurredAt: CarbonImmutable::now(),
        ));
    }

    private function activate(Request $request, Tenant $tenant): Tenant
    {
        $this->container->make(ManagesTenantContext::class)->set($tenant->id);
        $request->attributes->set(self::CURRENT_ATTRIBUTE, $tenant);

        return $tenant;
    }

    private function storedTenantId(Request $request): ?int
    {
        $stored = $request->session()->get(self::SESSION_KEY);
        $tenantId = is_array($stored) ? ($stored['tenant_id'] ?? null) : null;

        return is_int($tenantId) ? $tenantId : null;
    }

    /**
     * @return Builder<Tenant>
     */
    private function selectable(User $user): Builder
    {
        return Tenant::query()
            ->select(['tenants.*', 'core_tenant_user.last_selected_at as '.self::LAST_SELECTED_ATTRIBUTE])
            ->join('core_tenant_user', 'core_tenant_user.tenant_id', '=', 'tenants.id')
            ->where('core_tenant_user.user_id', $user->id)
            ->where('core_tenant_user.status', TenantMembershipStatus::Active->value)
            ->whereIn('tenants.status', [TenantStatus::Active->value, TenantStatus::Trial->value]);
    }
}

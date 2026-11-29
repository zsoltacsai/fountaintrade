<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\UpdateTenantModulesRequest;
use App\Http\Requests\Admin\UpdateTenantPlanRequest;
use App\Http\Requests\Admin\UpdateTenantStatusRequest;
use App\Models\User;
use App\Modules\ModuleManager;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class TenantController
{
    private const int PER_PAGE = 20;

    public function __construct(private ModuleManager $modules) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $tenants = Tenant::query()
            ->withCount('users')
            ->with(['entitlement.plan'])
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $query->where(static function (Builder $query) use ($search): void {
                    $term = '%'.$search.'%';
                    $query->where('name', 'like', $term)->orWhere('slug', 'like', $term);
                });
            })
            ->when($status !== '' && TenantStatus::tryFrom($status) !== null, static function (Builder $query) use ($status): void {
                $query->where('status', $status);
            })
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(static fn (Tenant $tenant): array => self::serializeRow($tenant));

        return Inertia::render('admin/tenants/Index', [
            'tenants' => $tenants,
            'filters' => ['search' => $search, 'status' => $status],
            'statuses' => array_map(static fn (TenantStatus $case): string => $case->value, TenantStatus::cases()),
        ]);
    }

    public function show(Tenant $tenant): Response
    {
        $tenant->load(['profile', 'entitlement.plan'])->loadCount('users');

        $moduleRows = TenantModule::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->get();

        $overrides = [];

        foreach ($moduleRows as $row) {
            $overrides[$row->module] = $row->enabled;
        }

        return Inertia::render('admin/tenants/Show', [
            'tenant' => [
                ...self::serializeRow($tenant),
                'settings' => $tenant->settings ?? [],
                'profile' => [
                    'company_name' => $tenant->profile?->company_name,
                    'tax_number' => $tenant->profile?->tax_number,
                    'contact_email' => $tenant->profile?->contact_email,
                    'phone' => $tenant->profile?->phone,
                ],
                'entitlement' => [
                    'plan' => $tenant->entitlement?->plan?->slug,
                    'addons' => $tenant->entitlement?->addons ?? [],
                    'limit_overrides' => $tenant->entitlement?->limit_overrides ?? [],
                ],
            ],
            'plans' => Plan::query()->orderBy('sort_order')->get()->map(static fn (Plan $plan): array => [
                'slug' => $plan->slug,
                'name' => $plan->name_hu,
                'is_public' => $plan->is_public,
            ])->all(),
            'modules' => [
                'installed' => array_keys($this->modules->all()),
                'overrides' => $overrides,
            ],
        ]);
    }

    public function updateStatus(
        UpdateTenantStatusRequest $request,
        Tenant $tenant,
        AuditLog $audit,
    ): RedirectResponse {
        $status = TenantStatus::from((string) $request->validated('status'));
        $previous = $tenant->status;

        $tenant->forceFill(['status' => $status])->save();

        $audit->record(new AuditEntry(
            action: 'platform.tenant.status_changed',
            tenantId: $tenant->id,
            actorId: $request->user() instanceof User ? $request->user()->id : null,
            subjectType: 'tenant',
            subjectId: $tenant->id,
            context: ['previous' => $previous->value, 'status' => $status->value],
        ));

        return back()->with('status', 'tenant-status-updated');
    }

    public function updatePlan(
        UpdateTenantPlanRequest $request,
        Tenant $tenant,
        Entitlements $entitlements,
    ): RedirectResponse {
        $entitlements->assignPlanForTenant(
            $tenant->id,
            (string) $request->validated('plan'),
            $request->addons(),
            $request->user() instanceof User ? $request->user()->email : null,
            'admin',
        );

        return back()->with('status', 'tenant-plan-updated');
    }

    public function updateModules(
        UpdateTenantModulesRequest $request,
        Tenant $tenant,
        Entitlements $entitlements,
    ): RedirectResponse {
        $actor = $request->user() instanceof User ? $request->user()->email : null;

        foreach ($request->modules() as $module => $enabled) {
            if (! $this->modules->has($module)) {
                continue;
            }

            if ($enabled) {
                $entitlements->enableModuleForTenant($tenant->id, $module, $actor, 'admin');
            } else {
                $entitlements->disableModuleForTenant($tenant->id, $module, $actor, 'admin');
            }
        }

        return back()->with('status', 'tenant-modules-updated');
    }

    public function resetModules(Tenant $tenant, Request $request, Entitlements $entitlements): RedirectResponse
    {
        $actor = $request->user() instanceof User ? $request->user()->email : null;

        foreach (array_keys($this->modules->all()) as $module) {
            $entitlements->resetModuleForTenant($tenant->id, $module, $actor, 'admin');
        }

        return back()->with('status', 'tenant-modules-reset');
    }

    /**
     * @return array<string, mixed>
     */
    private static function serializeRow(Tenant $tenant): array
    {
        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'status' => $tenant->status->value,
            'country_code' => $tenant->country_code,
            'currency_code' => $tenant->currency_code,
            'users_count' => (int) $tenant->getAttribute('users_count'),
            'plan' => $tenant->entitlement?->plan?->slug,
            'plan_name' => $tenant->entitlement?->plan?->name_hu,
            'created_at' => $tenant->created_at?->toIso8601String(),
        ];
    }
}

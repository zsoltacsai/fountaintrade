<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\UpdateTenantModulesRequest;
use App\Http\Requests\Admin\UpdateTenantPlanRequest;
use App\Http\Requests\Admin\UpdateTenantStatusRequest;
use App\Models\User;
use App\Modules\ModuleManager;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Contracts\Tenancy\TenantSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class TenantController
{
    public function __construct(
        private ModuleManager $modules,
        private TenantDirectory $directory,
        private Entitlements $entitlements,
        private PlanRepository $plans,
        private PersonalDataAccessLog $accessLog,
        private TenantLifecycle $lifecycle,
    ) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $statusValue = (string) $request->query('status', '');
        $status = $statusValue === '' ? null : TenantStatus::tryFrom($statusValue);

        $page = $this->directory->paginate($search, $status);

        return Inertia::render('admin/tenants/Index', [
            'tenants' => [
                'data' => array_map(static fn (TenantSummary $summary): array => self::summary($summary), $page->items),
                'total' => $page->total,
                'current_page' => $page->currentPage,
                'last_page' => $page->lastPage,
                'prev_page_url' => $page->previousUrl,
                'next_page_url' => $page->nextUrl,
            ],
            'filters' => ['search' => $search, 'status' => $statusValue],
            'statuses' => array_map(static fn (TenantStatus $case): string => $case->value, TenantStatus::cases()),
        ]);
    }

    public function show(string $tenant): Response
    {
        $detail = $this->directory->find((int) $tenant) ?? throw new NotFoundHttpException;

        $this->accessLog->record(new PersonalDataAccess(
            kind: PersonalDataAccessKind::Viewed,
            subjectType: 'core_tenant_profile',
            subjectId: $detail->summary->id,
            count: 1,
            purpose: 'platform_administration',
            fields: ['identity', 'contact'],
            tenantId: $detail->summary->id,
        ));

        return Inertia::render('admin/tenants/Show', [
            'tenant' => [
                ...self::summary($detail->summary),
                'deletion_scheduled_for' => $this->lifecycle->pendingDeletion($detail->summary->id)?->scheduledFor?->toIso8601String(),
                'settings' => $detail->settings,
                'profile' => [
                    'company_name' => $detail->companyName,
                    'tax_number' => $detail->taxNumber,
                    'contact_email' => $detail->contactEmail,
                    'phone' => $detail->phone,
                ],
                'entitlement' => [
                    'plan' => $detail->summary->planSlug,
                    'addons' => $detail->addons,
                    'limit_overrides' => $detail->limitOverrides,
                ],
            ],
            'plans' => $this->planOptions(),
            'modules' => [
                'installed' => array_keys($this->modules->all()),
                'overrides' => $this->entitlements->moduleOverridesFor((int) $tenant),
            ],
        ]);
    }

    public function updateStatus(UpdateTenantStatusRequest $request, string $tenant): RedirectResponse
    {
        $this->directory->changeStatus(
            (int) $tenant,
            TenantStatus::from((string) $request->validated('status')),
            $request->user() instanceof User ? $request->user()->id : null,
        );

        return back()->with('status', 'tenant-status-updated');
    }

    public function updatePlan(UpdateTenantPlanRequest $request, string $tenant): RedirectResponse
    {
        $this->entitlements->assignPlanForTenant(
            (int) $tenant,
            (string) $request->validated('plan'),
            $request->addons(),
            $request->user() instanceof User ? $request->user()->email : null,
            'admin',
        );

        return back()->with('status', 'tenant-plan-updated');
    }

    public function updateModules(UpdateTenantModulesRequest $request, string $tenant): RedirectResponse
    {
        $actor = $request->user() instanceof User ? $request->user()->email : null;
        $entitlements = $this->entitlements;

        foreach ($request->modules() as $module => $enabled) {
            if (! $this->modules->has($module)) {
                continue;
            }

            if ($enabled) {
                $entitlements->enableModuleForTenant((int) $tenant, $module, $actor, 'admin');
            } else {
                $entitlements->disableModuleForTenant((int) $tenant, $module, $actor, 'admin');
            }
        }

        return back()->with('status', 'tenant-modules-updated');
    }

    public function resetModules(string $tenant, Request $request): RedirectResponse
    {
        $actor = $request->user() instanceof User ? $request->user()->email : null;
        $entitlements = $this->entitlements;

        foreach (array_keys($this->modules->all()) as $module) {
            $entitlements->resetModuleForTenant((int) $tenant, $module, $actor, 'admin');
        }

        return back()->with('status', 'tenant-modules-reset');
    }

    /**
     * @return list<array{slug: string, name: string, is_public: bool}>
     */
    private function planOptions(): array
    {
        $plans = [];

        foreach ($this->plans->all() as $plan) {
            $plans[] = ['slug' => $plan->slug, 'name' => $plan->nameHu, 'is_public' => $plan->isPublic];
        }

        return $plans;
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(TenantSummary $summary): array
    {
        return [
            'id' => $summary->id,
            'name' => $summary->name,
            'slug' => $summary->slug,
            'status' => $summary->status->value,
            'country_code' => $summary->countryCode,
            'currency_code' => $summary->currencyCode,
            'users_count' => $summary->usersCount,
            'plan' => $summary->planSlug,
            'plan_name' => $summary->planName,
            'created_at' => $summary->createdAt?->toIso8601String(),
        ];
    }
}

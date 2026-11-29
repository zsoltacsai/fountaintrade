<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantDetail;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantPage;
use FountainTrade\Core\Contracts\Tenancy\TenantStats;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Contracts\Tenancy\TenantSummary;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantEntitlement;
use FountainTrade\Core\Models\TenantProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final readonly class EloquentTenantDirectory implements TenantDirectory
{
    private const int PER_PAGE = 20;

    public function __construct(private AuditLog $audit) {}

    public function paginate(?string $search, ?TenantStatus $status): TenantPage
    {
        $search = $search === null ? '' : trim($search);

        $paginator = Tenant::query()
            ->withCount('users')
            ->when($search !== '', static function (Builder $query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(static function (Builder $inner) use ($term): void {
                    $inner->where('name', 'like', $term)->orWhere('slug', 'like', $term);
                });
            })
            ->when($status !== null, static function (Builder $query) use ($status): void {
                $query->where('status', $status->value);
            })
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return new TenantPage(
            items: $this->summaries($paginator),
            total: $paginator->total(),
            currentPage: $paginator->currentPage(),
            lastPage: $paginator->lastPage(),
            previousUrl: $paginator->previousPageUrl(),
            nextUrl: $paginator->nextPageUrl(),
        );
    }

    public function find(int $tenantId): ?TenantDetail
    {
        $tenant = Tenant::query()->withCount('users')->find($tenantId);

        if (! $tenant instanceof Tenant) {
            return null;
        }

        $entitlement = $this->entitlement($tenant);
        $profile = TenantProfile::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->first();
        $companyName = $profile instanceof TenantProfile
            ? ($profile->short_name ?? $profile->legal_name)
            : null;

        return new TenantDetail(
            summary: $this->summary($tenant, $entitlement?->plan),
            settings: $tenant->settings ?? [],
            companyName: $companyName,
            taxNumber: $profile?->tax_number,
            contactEmail: $profile?->contact_email,
            phone: $profile?->contact_phone,
            addons: $entitlement === null ? [] : $entitlement->addons,
            limitOverrides: $entitlement === null ? [] : ($entitlement->limit_overrides ?? []),
        );
    }

    public function stats(): TenantStats
    {
        $counts = [];

        foreach (TenantStatus::cases() as $status) {
            $counts[$status->value] = Tenant::query()->where('status', $status->value)->count();
        }

        $usage = TenantEntitlement::query()
            ->withoutGlobalScopes()
            ->join('core_plans', 'core_plans.id', '=', 'core_tenant_entitlements.plan_id')
            ->selectRaw('core_plans.slug as slug, count(*) as total')
            ->groupBy('core_plans.slug')
            ->pluck('total', 'slug')
            ->all();

        $planUsage = [];

        foreach ($usage as $slug => $total) {
            $planUsage[(string) $slug] = (int) $total;
        }

        return new TenantStats(
            total: Tenant::query()->count(),
            active: $counts[TenantStatus::Active->value],
            trial: $counts[TenantStatus::Trial->value],
            suspended: $counts[TenantStatus::Suspended->value],
            users: (int) DB::table('users')->count(),
            plans: Plan::query()->count(),
            planUsage: $planUsage,
        );
    }

    public function changeStatus(int $tenantId, TenantStatus $status, ?int $actorId): void
    {
        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            throw new RuntimeException(sprintf('Tenant [%d] does not exist.', $tenantId));
        }

        $previous = $tenant->status;

        if ($previous === $status) {
            return;
        }

        $tenant->forceFill(['status' => $status])->save();

        $this->audit->record(new AuditEntry(
            action: 'platform.tenant.status_changed',
            tenantId: $tenant->id,
            actorId: $actorId,
            subjectType: 'tenant',
            subjectId: $tenant->id,
            context: ['previous' => $previous->value, 'status' => $status->value],
        ));
    }

    /**
     * @param  LengthAwarePaginator<int, Tenant>  $paginator
     * @return list<TenantSummary>
     */
    private function summaries(LengthAwarePaginator $paginator): array
    {
        $tenants = $paginator->getCollection();

        $entitlements = TenantEntitlement::query()
            ->withoutGlobalScopes()
            ->with('plan')
            ->whereIn('tenant_id', $tenants->pluck('id')->all())
            ->get()
            ->keyBy('tenant_id');

        $summaries = [];

        foreach ($tenants as $tenant) {
            $entitlement = $entitlements->get($tenant->id);

            $summaries[] = $this->summary(
                $tenant,
                $entitlement instanceof TenantEntitlement ? $entitlement->plan : null,
            );
        }

        return $summaries;
    }

    private function summary(Tenant $tenant, ?Plan $plan): TenantSummary
    {
        return new TenantSummary(
            id: $tenant->id,
            name: $tenant->name,
            slug: $tenant->slug,
            status: $tenant->status,
            countryCode: $tenant->country_code,
            currencyCode: $tenant->currency_code,
            usersCount: (int) $tenant->getAttribute('users_count'),
            planSlug: $plan?->slug,
            planName: $plan?->name_hu,
            createdAt: $tenant->created_at?->toImmutable(),
        );
    }

    private function entitlement(Tenant $tenant): ?TenantEntitlement
    {
        return TenantEntitlement::query()
            ->withoutGlobalScopes()
            ->with('plan')
            ->where('tenant_id', $tenant->id)
            ->first();
    }
}

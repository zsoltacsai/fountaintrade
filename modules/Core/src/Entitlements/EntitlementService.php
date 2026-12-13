<?php

declare(strict_types=1);

namespace FountainTrade\Core\Entitlements;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Entitlements\AddonNotEligible;
use FountainTrade\Core\Contracts\Entitlements\AddonNotFound;
use FountainTrade\Core\Contracts\Entitlements\AddonSlug;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\LimitExceeded;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Events\PlanChanged;
use FountainTrade\Core\Events\TenantEntitlementOverridden;
use FountainTrade\Core\Events\TenantModuleEntitlementChanged;
use FountainTrade\Core\Models\Addon;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\TenantEntitlement;
use FountainTrade\Core\Models\TenantModule;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;

/**
 * @phpstan-import-type CachedCatalog from EntitlementCache
 * @phpstan-import-type CachedPlan from EntitlementCache
 * @phpstan-import-type CachedTenantState from EntitlementCache
 */
final class EntitlementService implements Entitlements
{
    /**
     * @var array<string, array{
     *     plan: PlanData|null,
     *     addons: list<string>,
     *     modules: array<string, bool>,
     *     features: array<string, bool>,
     *     limits: array<string, int|null>
     * }>
     */
    private array $resolved = [];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly ManagesTenantContext $tenantContextManager,
        private readonly EntitlementCache $cache,
        private readonly ConnectionInterface $database,
    ) {}

    public function hasModule(string $module): bool
    {
        $normalized = strtolower(trim($module));

        if ($normalized === '') {
            return false;
        }

        return $this->resolveCurrent()['modules'][$normalized] ?? false;
    }

    public function canUseFeature(string $feature): bool
    {
        $normalized = strtolower(trim($feature));

        if ($normalized === '') {
            return false;
        }

        return $this->resolveCurrent()['features'][$normalized] ?? false;
    }

    public function hasPlan(): bool
    {
        return $this->resolveCurrent()['plan'] instanceof PlanData;
    }

    public function limit(string $key): ?int
    {
        $normalized = trim($key);

        if ($normalized === '') {
            return 0;
        }

        $limits = $this->resolveCurrent()['limits'];

        return array_key_exists($normalized, $limits) ? $limits[$normalized] : 0;
    }

    public function withinLimit(string $key, int $currentCount): bool
    {
        if ($currentCount < 0) {
            throw new InvalidArgumentException('Current count cannot be negative.');
        }

        $limit = $this->limit($key);

        if ($limit === null) {
            return true;
        }

        return $currentCount <= $limit;
    }

    public function assertWithinLimit(string $key, int $currentCount): void
    {
        if ($currentCount < 0) {
            throw new InvalidArgumentException('Current count cannot be negative.');
        }

        $limit = $this->limit($key);

        if ($limit !== null && $currentCount > $limit) {
            throw LimitExceeded::forLimit($key, $limit, $currentCount);
        }
    }

    public function enableModuleForTenant(
        int|string $tenantId,
        string $module,
        ?string $actor = null,
        ?string $source = null,
    ): void {
        $this->setModuleForTenant($tenantId, $module, true, $actor, $source);
    }

    public function disableModuleForTenant(
        int|string $tenantId,
        string $module,
        ?string $actor = null,
        ?string $source = null,
    ): void {
        $this->setModuleForTenant($tenantId, $module, false, $actor, $source);
    }

    public function resetModuleForTenant(
        int|string $tenantId,
        string $module,
        ?string $actor = null,
        ?string $source = null,
    ): void {
        $normalizedModule = $this->normalizeModule($module);
        $normalizedTenantId = $this->requireExistingTenant($tenantId);

        $previous = $this->tenantContextManager->runAs($normalizedTenantId, function () use ($normalizedModule): ?bool {
            return $this->database->transaction(function () use ($normalizedModule): ?bool {
                $record = TenantModule::query()->where('module', $normalizedModule)->lockForUpdate()->first();

                if (! $record instanceof TenantModule) {
                    return null;
                }

                $previous = (bool) $record->enabled;
                $record->delete();

                return $previous;
            });
        });

        $this->forget($normalizedTenantId);

        if ($previous !== null) {
            Event::dispatch(new TenantModuleEntitlementChanged(
                tenantId: (int) $normalizedTenantId,
                module: $normalizedModule,
                previous: $previous,
                current: null,
                actor: $actor,
                source: $source,
                occurredAt: CarbonImmutable::now(),
            ));
        }
    }

    public function assignPlanForTenant(
        int|string $tenantId,
        PlanSlug|string $plan,
        array $addons = [],
        ?string $actor = null,
        ?string $source = null,
    ): void {
        $normalizedTenantId = $this->requireExistingTenant($tenantId);
        $planSlug = $plan instanceof PlanSlug ? $plan->value : strtolower(trim($plan));
        $planModel = Plan::query()->where('slug', $planSlug)->first();

        if (! $planModel instanceof Plan) {
            throw PlanNotFound::slug($planSlug);
        }

        $normalizedAddons = $this->validateAddons($addons);

        /** @var array{changed: bool, previousPlan: string|null, previousAddons: list<string>} $result */
        $result = $this->tenantContextManager->runAs($normalizedTenantId, function () use ($planModel, $normalizedAddons, $actor, $source): array {
            return $this->database->transaction(function () use ($planModel, $normalizedAddons, $actor, $source): array {
                $existing = TenantEntitlement::query()->with('plan')->lockForUpdate()->first();

                $previousPlan = $existing?->plan->slug;
                $previousAddons = $existing instanceof TenantEntitlement
                    ? array_values(array_filter($existing->addons, is_string(...)))
                    : [];

                $this->assertAddonsEligible($planModel->slug, $normalizedAddons, $previousAddons);

                if (! $existing instanceof TenantEntitlement) {
                    TenantEntitlement::query()->create([
                        'plan_id' => $planModel->id,
                        'addons' => $normalizedAddons,
                        'changed_by' => $this->truncateAudit($actor),
                        'changed_from' => $this->truncateAudit($source),
                    ]);

                    return [
                        'changed' => true,
                        'previousPlan' => null,
                        'previousAddons' => [],
                    ];
                }

                $changed = $previousPlan !== $planModel->slug || $previousAddons !== $normalizedAddons;

                if ($changed) {
                    $existing->forceFill([
                        'plan_id' => $planModel->id,
                        'addons' => $normalizedAddons,
                        'changed_by' => $this->truncateAudit($actor),
                        'changed_from' => $this->truncateAudit($source),
                    ])->save();
                }

                return [
                    'changed' => $changed,
                    'previousPlan' => $previousPlan,
                    'previousAddons' => $previousAddons,
                ];
            });
        });

        $this->forget($normalizedTenantId);

        if ($result['changed']) {
            Event::dispatch(new PlanChanged(
                tenantId: (int) $normalizedTenantId,
                previousPlan: $result['previousPlan'],
                newPlan: $planModel->slug,
                previousAddons: $result['previousAddons'],
                newAddons: $normalizedAddons,
                actor: $actor,
                source: $source,
                occurredAt: CarbonImmutable::now(),
            ));
        }
    }

    public function setAddonsForTenant(
        int|string $tenantId,
        array $addons,
        ?string $actor = null,
        ?string $source = null,
    ): void {
        $normalizedTenantId = $this->requireExistingTenant($tenantId);
        $normalizedAddons = $this->validateAddons($addons);

        /** @var array{changed: bool, planSlug: string, previousAddons: list<string>} $result */
        $result = $this->tenantContextManager->runAs($normalizedTenantId, function () use ($normalizedAddons, $actor, $source): array {
            return $this->database->transaction(function () use ($normalizedAddons, $actor, $source): array {
                $existing = TenantEntitlement::query()->with('plan')->lockForUpdate()->first();

                if (! $existing instanceof TenantEntitlement) {
                    throw PlanNotFound::slug('(unassigned)');
                }

                $previousAddons = array_values(array_filter($existing->addons, is_string(...)));
                $this->assertAddonsEligible($existing->plan->slug, $normalizedAddons, $previousAddons);
                $changed = $previousAddons !== $normalizedAddons;

                if ($changed) {
                    $existing->forceFill([
                        'addons' => $normalizedAddons,
                        'changed_by' => $this->truncateAudit($actor),
                        'changed_from' => $this->truncateAudit($source),
                    ])->save();
                }

                return [
                    'changed' => $changed,
                    'planSlug' => $existing->plan->slug,
                    'previousAddons' => $previousAddons,
                ];
            });
        });

        $this->forget($normalizedTenantId);

        if ($result['changed']) {
            Event::dispatch(new PlanChanged(
                tenantId: (int) $normalizedTenantId,
                previousPlan: $result['planSlug'],
                newPlan: $result['planSlug'],
                previousAddons: $result['previousAddons'],
                newAddons: $normalizedAddons,
                actor: $actor,
                source: $source,
                occurredAt: CarbonImmutable::now(),
            ));
        }
    }

    public function setLimitOverrideForTenant(
        int|string $tenantId,
        string $key,
        ?int $limit,
        ?string $actor = null,
        ?string $source = null,
    ): void {
        $normalizedKey = trim($key);

        if ($normalizedKey === '') {
            throw new InvalidArgumentException('Limit key cannot be empty.');
        }

        if ($limit !== null && $limit < 0) {
            throw new InvalidArgumentException('Limit override cannot be negative.');
        }

        $normalizedTenantId = $this->requireExistingTenant($tenantId);

        /** @var array{changed: bool, previous: int|null} $result */
        $result = $this->tenantContextManager->runAs($normalizedTenantId, function () use ($normalizedKey, $limit, $actor, $source): array {
            return $this->database->transaction(function () use ($normalizedKey, $limit, $actor, $source): array {
                $existing = TenantEntitlement::query()->lockForUpdate()->first();

                if (! $existing instanceof TenantEntitlement) {
                    throw PlanNotFound::slug('(unassigned)');
                }

                $overrides = is_array($existing->limit_overrides) ? $existing->limit_overrides : [];
                $hadKey = array_key_exists($normalizedKey, $overrides);
                $previous = $hadKey ? $overrides[$normalizedKey] : null;
                $changed = ! $hadKey || $previous !== $limit;

                if ($changed) {
                    $overrides[$normalizedKey] = $limit;
                    ksort($overrides);
                    $existing->forceFill([
                        'limit_overrides' => $overrides,
                        'changed_by' => $this->truncateAudit($actor),
                        'changed_from' => $this->truncateAudit($source),
                    ])->save();
                }

                return [
                    'changed' => $changed,
                    'previous' => $previous,
                ];
            });
        });

        $this->forget($normalizedTenantId);

        if ($result['changed']) {
            Event::dispatch(new TenantEntitlementOverridden(
                tenantId: (int) $normalizedTenantId,
                type: 'limit',
                key: $normalizedKey,
                previous: $result['previous'],
                current: $limit,
                actor: $actor,
                source: $source,
                occurredAt: CarbonImmutable::now(),
            ));
        }
    }

    public function clearLimitOverrideForTenant(
        int|string $tenantId,
        string $key,
        ?string $actor = null,
        ?string $source = null,
    ): void {
        $normalizedKey = trim($key);
        $normalizedTenantId = $this->requireExistingTenant($tenantId);

        /** @var array{changed: bool, previous: int|null} $result */
        $result = $this->tenantContextManager->runAs($normalizedTenantId, function () use ($normalizedKey, $actor, $source): array {
            return $this->database->transaction(function () use ($normalizedKey, $actor, $source): array {
                $existing = TenantEntitlement::query()->lockForUpdate()->first();

                if (! $existing instanceof TenantEntitlement) {
                    return ['changed' => false, 'previous' => null];
                }

                $overrides = is_array($existing->limit_overrides) ? $existing->limit_overrides : [];

                if (! array_key_exists($normalizedKey, $overrides)) {
                    return ['changed' => false, 'previous' => null];
                }

                $previous = $overrides[$normalizedKey];
                unset($overrides[$normalizedKey]);

                $existing->forceFill([
                    'limit_overrides' => $overrides === [] ? null : $overrides,
                    'changed_by' => $this->truncateAudit($actor),
                    'changed_from' => $this->truncateAudit($source),
                ])->save();

                return ['changed' => true, 'previous' => $previous];
            });
        });

        $this->forget($normalizedTenantId);

        if ($result['changed']) {
            Event::dispatch(new TenantEntitlementOverridden(
                tenantId: (int) $normalizedTenantId,
                type: 'limit',
                key: $normalizedKey,
                previous: $result['previous'],
                current: null,
                actor: $actor,
                source: $source,
                occurredAt: CarbonImmutable::now(),
            ));
        }
    }

    public function setFeatureOverrideForTenant(
        int|string $tenantId,
        string $feature,
        bool $enabled,
        ?string $actor = null,
        ?string $source = null,
    ): void {
        $normalizedFeature = strtolower(trim($feature));

        if ($normalizedFeature === '') {
            throw new InvalidArgumentException('Feature key cannot be empty.');
        }

        $normalizedTenantId = $this->requireExistingTenant($tenantId);

        /** @var array{changed: bool, previous: bool|null} $result */
        $result = $this->tenantContextManager->runAs($normalizedTenantId, function () use ($normalizedFeature, $enabled, $actor, $source): array {
            return $this->database->transaction(function () use ($normalizedFeature, $enabled, $actor, $source): array {
                $existing = TenantEntitlement::query()->lockForUpdate()->first();

                if (! $existing instanceof TenantEntitlement) {
                    throw PlanNotFound::slug('(unassigned)');
                }

                $overrides = is_array($existing->feature_overrides) ? $existing->feature_overrides : [];
                $hadKey = array_key_exists($normalizedFeature, $overrides);
                $previous = $hadKey ? (bool) $overrides[$normalizedFeature] : null;
                $changed = ! $hadKey || $previous !== $enabled;

                if ($changed) {
                    $overrides[$normalizedFeature] = $enabled;
                    ksort($overrides);
                    $existing->forceFill([
                        'feature_overrides' => $overrides,
                        'changed_by' => $this->truncateAudit($actor),
                        'changed_from' => $this->truncateAudit($source),
                    ])->save();
                }

                return ['changed' => $changed, 'previous' => $previous];
            });
        });

        $this->forget($normalizedTenantId);

        if ($result['changed']) {
            Event::dispatch(new TenantEntitlementOverridden(
                tenantId: (int) $normalizedTenantId,
                type: 'feature',
                key: $normalizedFeature,
                previous: $result['previous'],
                current: $enabled,
                actor: $actor,
                source: $source,
                occurredAt: CarbonImmutable::now(),
            ));
        }
    }

    public function clearFeatureOverrideForTenant(
        int|string $tenantId,
        string $feature,
        ?string $actor = null,
        ?string $source = null,
    ): void {
        $normalizedFeature = strtolower(trim($feature));
        $normalizedTenantId = $this->requireExistingTenant($tenantId);

        /** @var array{changed: bool, previous: bool|null} $result */
        $result = $this->tenantContextManager->runAs($normalizedTenantId, function () use ($normalizedFeature, $actor, $source): array {
            return $this->database->transaction(function () use ($normalizedFeature, $actor, $source): array {
                $existing = TenantEntitlement::query()->lockForUpdate()->first();

                if (! $existing instanceof TenantEntitlement) {
                    return ['changed' => false, 'previous' => null];
                }

                $overrides = is_array($existing->feature_overrides) ? $existing->feature_overrides : [];

                if (! array_key_exists($normalizedFeature, $overrides)) {
                    return ['changed' => false, 'previous' => null];
                }

                $previous = (bool) $overrides[$normalizedFeature];
                unset($overrides[$normalizedFeature]);

                $existing->forceFill([
                    'feature_overrides' => $overrides === [] ? null : $overrides,
                    'changed_by' => $this->truncateAudit($actor),
                    'changed_from' => $this->truncateAudit($source),
                ])->save();

                return ['changed' => true, 'previous' => $previous];
            });
        });

        $this->forget($normalizedTenantId);

        if ($result['changed']) {
            Event::dispatch(new TenantEntitlementOverridden(
                tenantId: (int) $normalizedTenantId,
                type: 'feature',
                key: $normalizedFeature,
                previous: $result['previous'],
                current: null,
                actor: $actor,
                source: $source,
                occurredAt: CarbonImmutable::now(),
            ));
        }
    }

    public function currentPlan(): ?PlanData
    {
        return $this->resolveCurrent()['plan'];
    }

    public function activeAddons(): array
    {
        return $this->resolveCurrent()['addons'];
    }

    /**
     * @return array<string, bool>
     */
    public function moduleOverridesFor(int|string $tenantId): array
    {
        $overrides = [];

        $records = TenantModule::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', (int) $tenantId)
            ->get();

        foreach ($records as $record) {
            $overrides[$record->module] = $record->enabled;
        }

        return $overrides;
    }

    public function enabledModules(): array
    {
        $modules = array_keys(array_filter($this->resolveCurrent()['modules']));
        sort($modules);

        return $modules;
    }

    public function forget(int|string|null $tenantId = null): void
    {
        if ($tenantId === null) {
            $this->resolved = [];

            $current = $this->tenantContext->currentTenantId();

            if ($current !== null && $current !== '') {
                $this->cache->forgetTenant($current);
            }

            return;
        }

        $key = (string) $tenantId;
        unset($this->resolved[$key]);
        $this->cache->forgetTenant($key);
    }

    private function setModuleForTenant(
        int|string $tenantId,
        string $module,
        bool $enabled,
        ?string $actor,
        ?string $source,
    ): void {
        $normalizedModule = $this->normalizeModule($module);
        $normalizedTenantId = $this->requireExistingTenant($tenantId);

        /** @var array{changed: bool, previous: bool|null} $result */
        $result = $this->tenantContextManager->runAs($normalizedTenantId, function () use ($normalizedModule, $enabled, $actor, $source): array {
            return $this->database->transaction(function () use ($normalizedModule, $enabled, $actor, $source): array {
                $record = TenantModule::query()->where('module', $normalizedModule)->lockForUpdate()->first();
                $previous = $record instanceof TenantModule ? (bool) $record->enabled : null;

                if ($previous === $enabled) {
                    return ['changed' => false, 'previous' => $previous];
                }

                if ($record instanceof TenantModule) {
                    $record->forceFill([
                        'enabled' => $enabled,
                        'changed_by' => $this->truncateAudit($actor),
                        'changed_from' => $this->truncateAudit($source),
                    ])->save();
                } else {
                    TenantModule::query()->create([
                        'module' => $normalizedModule,
                        'enabled' => $enabled,
                        'changed_by' => $this->truncateAudit($actor),
                        'changed_from' => $this->truncateAudit($source),
                    ]);
                }

                return ['changed' => true, 'previous' => $previous];
            });
        });

        $this->forget($normalizedTenantId);

        if ($result['changed']) {
            Event::dispatch(new TenantModuleEntitlementChanged(
                tenantId: (int) $normalizedTenantId,
                module: $normalizedModule,
                previous: $result['previous'],
                current: $enabled,
                actor: $actor,
                source: $source,
                occurredAt: CarbonImmutable::now(),
            ));
        }
    }

    /**
     * @return array{
     *     plan: PlanData|null,
     *     addons: list<string>,
     *     modules: array<string, bool>,
     *     features: array<string, bool>,
     *     limits: array<string, int|null>
     * }
     */
    private function resolveCurrent(): array
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forEntitlements();
        }

        if (isset($this->resolved[$tenantId])) {
            return $this->resolved[$tenantId];
        }

        $loaded = $this->cache->loadForTenant($tenantId, $this->tenantContext);

        return $this->resolved[$tenantId] = $this->compute($loaded['catalog'], $loaded['tenant']);
    }

    /**
     * @param  CachedCatalog  $catalog
     * @param  CachedTenantState  $tenantState
     * @return array{
     *     plan: PlanData|null,
     *     addons: list<string>,
     *     modules: array<string, bool>,
     *     features: array<string, bool>,
     *     limits: array<string, int|null>
     * }
     */
    private function compute(array $catalog, array $tenantState): array
    {
        $planSlug = $tenantState['plan_slug'];
        $cachedPlan = $planSlug !== null ? ($catalog['plans'][$planSlug] ?? null) : null;
        $planData = $cachedPlan !== null ? $this->toPlanData($cachedPlan) : null;

        $activeAddons = array_values(array_unique(array_filter(
            [...($cachedPlan['included_addons'] ?? []), ...$tenantState['addons']],
            static fn (string $slug): bool => isset($catalog['addons'][$slug]),
        )));
        sort($activeAddons);

        $modules = [];
        $planDefaultModules = $cachedPlan['default_modules'] ?? [];

        foreach ($planDefaultModules as $module) {
            $modules[$module] = true;
        }

        foreach ($activeAddons as $addonSlug) {
            foreach ($catalog['addons'][$addonSlug]['modules'] as $module) {
                $modules[$module] = true;
            }
        }

        foreach ($tenantState['module_overrides'] as $module => $enabled) {
            $modules[$module] = $enabled;
        }

        $features = [];

        foreach ($cachedPlan['default_features'] ?? [] as $feature) {
            $features[$feature] = true;
        }

        foreach ($activeAddons as $addonSlug) {
            foreach ($catalog['addons'][$addonSlug]['features'] as $feature) {
                $features[$feature] = true;
            }
        }

        foreach ($tenantState['module_overrides'] as $module => $enabled) {
            if (! $enabled) {
                foreach ($catalog['module_features'][$module] ?? [] as $feature) {
                    $features[$feature] = false;
                }

                foreach (array_keys($features) as $feature) {
                    if ($feature === $module || str_starts_with($feature, $module.'.')) {
                        $features[$feature] = false;
                    }
                }
            } elseif (! in_array($module, $planDefaultModules, true)) {
                foreach ($catalog['module_features'][$module] ?? [] as $feature) {
                    $features[$feature] = true;
                }
            }
        }

        foreach ($tenantState['feature_overrides'] as $feature => $enabled) {
            $features[$feature] = $enabled;
        }

        /** @var array<string, int|null> $limits */
        $limits = $cachedPlan['default_limits'] ?? [];

        foreach ($activeAddons as $addonSlug) {
            $addon = $catalog['addons'][$addonSlug];

            foreach ($addon['limit_bonuses'] as $key => $bonus) {
                if (array_key_exists($key, $limits)) {
                    if ($limits[$key] !== null) {
                        $limits[$key] += $bonus;
                    }
                } else {
                    $limits[$key] = $bonus;
                }
            }

            if ($planSlug !== null && isset($addon['plan_limits'][$planSlug])) {
                foreach ($addon['plan_limits'][$planSlug] as $key => $value) {
                    $limits[$key] = $value;
                }
            }
        }

        foreach ($tenantState['limit_overrides'] as $key => $value) {
            $limits[$key] = $value;
        }

        return [
            'plan' => $planData,
            'addons' => $activeAddons,
            'modules' => $modules,
            'features' => $features,
            'limits' => $limits,
        ];
    }

    /**
     * @param  CachedPlan  $cachedPlan
     */
    private function toPlanData(array $cachedPlan): PlanData
    {
        $prices = [];

        foreach ($cachedPlan['prices'] as $currency => $minor) {
            $prices[$currency] = Money::ofMinor($minor, $currency);
        }

        return new PlanData(
            id: $cachedPlan['id'],
            slug: $cachedPlan['slug'],
            nameHu: $cachedPlan['name_hu'],
            nameEn: $cachedPlan['name_en'],
            descriptionHu: $cachedPlan['description_hu'],
            descriptionEn: $cachedPlan['description_en'],
            isPublic: $cachedPlan['is_public'],
            sortOrder: $cachedPlan['sort_order'],
            prices: $prices,
            defaultLimits: $cachedPlan['default_limits'],
            defaultModules: $cachedPlan['default_modules'],
            defaultFeatures: $cachedPlan['default_features'],
            includedAddons: $cachedPlan['included_addons'],
        );
    }

    private function normalizeModule(string $module): string
    {
        $normalized = strtolower(trim($module));

        if ($normalized === '') {
            throw new InvalidArgumentException('Module name cannot be empty.');
        }

        return $normalized;
    }

    private function requireExistingTenant(int|string $tenantId): string
    {
        $normalized = (string) $tenantId;

        if ($normalized === '' || ! $this->tenantContext->exists($normalized)) {
            throw MissingTenantContext::forEntitlements();
        }

        return $normalized;
    }

    /**
     * @param  list<string>  $addons
     * @param  list<string>  $alreadyHeld
     */
    private function assertAddonsEligible(string $planSlug, array $addons, array $alreadyHeld): void
    {
        $added = array_values(array_diff($addons, $alreadyHeld));

        if ($added === []) {
            return;
        }

        foreach (Addon::query()->whereIn('slug', $added)->get() as $addon) {
            if (! $addon->toData()->isEligibleFor($planSlug)) {
                throw AddonNotEligible::for($addon->slug, $planSlug);
            }
        }
    }

    /**
     * @param  list<AddonSlug|string>  $addons
     * @return list<string>
     */
    private function validateAddons(array $addons): array
    {
        $normalized = [];

        foreach ($addons as $addon) {
            $slug = $addon instanceof AddonSlug ? $addon->value : strtolower(trim($addon));

            if ($slug !== '') {
                $normalized[$slug] = true;
            }
        }

        $slugs = array_keys($normalized);
        sort($slugs);

        if ($slugs === []) {
            return [];
        }

        /** @var list<string> $found */
        $found = Addon::query()->whereIn('slug', $slugs)->pluck('slug')->all();

        foreach ($slugs as $slug) {
            if (! in_array($slug, $found, true)) {
                throw AddonNotFound::slug($slug);
            }
        }

        return array_map(strval(...), $slugs);
    }

    private function truncateAudit(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_substr($value, 0, 191);
    }
}

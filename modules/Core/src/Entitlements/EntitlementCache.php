<?php

declare(strict_types=1);

namespace FountainTrade\Core\Entitlements;

use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Models\Addon;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\TenantEntitlement;
use FountainTrade\Core\Models\TenantModule;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\ConnectionInterface;

/**
 * @phpstan-type CachedPlan array{
 *     id: int,
 *     slug: string,
 *     name_hu: string,
 *     name_en: string,
 *     description_hu: string,
 *     description_en: string,
 *     is_public: bool,
 *     sort_order: int,
 *     prices: array<string, int>,
 *     default_limits: array<string, int|null>,
 *     default_modules: list<string>,
 *     default_features: list<string>,
 *     included_addons: list<string>
 * }
 * @phpstan-type CachedAddon array{
 *     id: int,
 *     slug: string,
 *     modules: list<string>,
 *     features: list<string>,
 *     limit_bonuses: array<string, int>,
 *     plan_limits: array<string, array<string, int|null>>,
 *     eligible_plans: list<string>|null
 * }
 * @phpstan-type CachedCatalog array{
 *     plans: array<string, CachedPlan>,
 *     plans_by_id: array<int, string>,
 *     addons: array<string, CachedAddon>,
 *     module_features: array<string, list<string>>
 * }
 * @phpstan-type CachedTenantState array{
 *     plan_slug: string|null,
 *     addons: list<string>,
 *     limit_overrides: array<string, int|null>,
 *     feature_overrides: array<string, bool>,
 *     module_overrides: array<string, bool>
 * }
 */
final readonly class EntitlementCache
{
    public const string PLANS_TABLE = 'core_plans';

    public const string ADDONS_TABLE = 'core_addons';

    public const string TENANT_ENTITLEMENTS_TABLE = 'core_tenant_entitlements';

    public const string TENANT_MODULES_TABLE = 'core_tenant_modules';

    public function __construct(
        private ConnectionInterface $database,
        private CacheRepository $cache,
        private int $ttl,
        private string $prefix,
    ) {}

    /**
     * @return array{catalog: CachedCatalog, tenant: CachedTenantState}
     */
    public function loadForTenant(string $tenantId, TenantContext $tenantContext): array
    {
        $catalogKey = $this->catalogKey();
        $tenantKey = $this->tenantKey($tenantId);

        $cached = $this->cache->many([$catalogKey, $tenantKey]);
        $rawCatalog = $cached[$catalogKey] ?? null;
        $rawTenant = $cached[$tenantKey] ?? null;

        $fresh = [];

        if ($this->isValidCatalog($rawCatalog)) {
            $catalog = $rawCatalog;
        } else {
            $catalog = $this->queryCatalog();
            $fresh[$catalogKey] = $catalog;
        }

        if ($this->isValidTenantState($rawTenant)) {
            $tenantState = $rawTenant;
        } else {
            if (! $tenantContext->exists($tenantId)) {
                throw MissingTenantContext::forEntitlements();
            }

            $tenantState = $this->queryTenantState($catalog);
            $fresh[$tenantKey] = $tenantState;
        }

        if ($fresh !== []) {
            $this->cache->putMany($fresh, $this->ttl);
        }

        return [
            'catalog' => $catalog,
            'tenant' => $tenantState,
        ];
    }

    public function forgetTenant(int|string $tenantId): void
    {
        $this->cache->forget($this->tenantKey((string) $tenantId));
    }

    public function forgetCatalog(): void
    {
        $this->cache->forget($this->catalogKey());
    }

    public function catalogKey(): string
    {
        return $this->prefix.'catalog:v1';
    }

    public function tenantKey(string $tenantId): string
    {
        return $this->prefix.'tenant:'.$tenantId.':v1';
    }

    /**
     * @return CachedCatalog
     */
    private function queryCatalog(): array
    {
        $plans = [];
        $plansById = [];
        $moduleFeatures = [];

        foreach (Plan::query()->orderBy('sort_order')->orderBy('id')->get() as $plan) {
            $prices = [];

            foreach ($plan->prices as $currency => $minor) {
                $prices[strtoupper($currency)] = $minor;
            }

            $features = $plan->default_features;

            foreach ($features as $feature) {
                if (str_contains($feature, '.')) {
                    $prefix = explode('.', $feature, 2)[0];
                    $moduleFeatures[$prefix][$feature] = true;
                }
            }

            $plans[$plan->slug] = [
                'id' => (int) $plan->id,
                'slug' => $plan->slug,
                'name_hu' => $plan->name_hu,
                'name_en' => $plan->name_en,
                'description_hu' => $plan->description_hu,
                'description_en' => $plan->description_en,
                'is_public' => (bool) $plan->is_public,
                'sort_order' => (int) $plan->sort_order,
                'prices' => $prices,
                'default_limits' => $plan->default_limits,
                'default_modules' => $plan->default_modules,
                'default_features' => $features,
                'included_addons' => $plan->included_addons,
            ];
            $plansById[(int) $plan->id] = $plan->slug;
        }

        $addons = [];

        foreach (Addon::query()->orderBy('slug')->get() as $addon) {
            $features = $addon->features;

            foreach ($features as $feature) {
                if (str_contains($feature, '.')) {
                    $prefix = explode('.', $feature, 2)[0];
                    $moduleFeatures[$prefix][$feature] = true;
                }
            }

            $addons[$addon->slug] = [
                'id' => (int) $addon->id,
                'slug' => $addon->slug,
                'modules' => $addon->modules,
                'features' => $features,
                'limit_bonuses' => $addon->limit_bonuses,
                'plan_limits' => $addon->plan_limits,
                'eligible_plans' => $addon->eligible_plans,
            ];
        }

        $normalizedModuleFeatures = [];

        foreach ($moduleFeatures as $module => $set) {
            $keys = array_keys($set);
            sort($keys);
            $normalizedModuleFeatures[$module] = array_map(strval(...), $keys);
        }

        return [
            'plans' => $plans,
            'plans_by_id' => $plansById,
            'addons' => $addons,
            'module_features' => $normalizedModuleFeatures,
        ];
    }

    /**
     * @param  CachedCatalog  $catalog
     * @return CachedTenantState
     */
    private function queryTenantState(array $catalog): array
    {
        $entitlement = TenantEntitlement::query()->first();

        $planSlug = null;
        $addons = [];
        $limitOverrides = [];
        $featureOverrides = [];

        if ($entitlement instanceof TenantEntitlement) {
            $planSlug = $catalog['plans_by_id'][(int) $entitlement->plan_id] ?? null;

            if ($planSlug === null) {
                $planSlug = $this->database->table(self::PLANS_TABLE)
                    ->where('id', $entitlement->plan_id)
                    ->value('slug');
                $planSlug = is_string($planSlug) ? $planSlug : null;
            }

            $addons = $entitlement->addons;

            if (is_array($entitlement->limit_overrides)) {
                $limitOverrides = $entitlement->limit_overrides;
            }

            if (is_array($entitlement->feature_overrides)) {
                $featureOverrides = $entitlement->feature_overrides;
            }
        }

        $moduleOverrides = [];

        foreach (TenantModule::query()->orderBy('module')->get() as $override) {
            $moduleOverrides[$override->module] = (bool) $override->enabled;
        }

        return [
            'plan_slug' => $planSlug,
            'addons' => $addons,
            'limit_overrides' => $limitOverrides,
            'feature_overrides' => $featureOverrides,
            'module_overrides' => $moduleOverrides,
        ];
    }

    /**
     * @phpstan-assert-if-true CachedCatalog $value
     */
    private function isValidCatalog(mixed $value): bool
    {
        return is_array($value)
            && isset($value['plans'], $value['plans_by_id'], $value['addons'], $value['module_features'])
            && is_array($value['plans'])
            && is_array($value['plans_by_id'])
            && is_array($value['addons'])
            && is_array($value['module_features']);
    }

    /**
     * @phpstan-assert-if-true CachedTenantState $value
     */
    private function isValidTenantState(mixed $value): bool
    {
        return is_array($value)
            && array_key_exists('plan_slug', $value)
            && isset($value['addons'], $value['limit_overrides'], $value['feature_overrides'], $value['module_overrides'])
            && is_array($value['addons'])
            && is_array($value['limit_overrides'])
            && is_array($value['feature_overrides'])
            && is_array($value['module_overrides']);
    }
}

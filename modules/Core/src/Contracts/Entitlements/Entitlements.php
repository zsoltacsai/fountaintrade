<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Entitlements;

interface Entitlements
{
    public function hasModule(string $module): bool;

    public function canUseFeature(string $feature): bool;

    public function hasPlan(): bool;

    public function limit(string $key): ?int;

    public function withinLimit(string $key, int $currentCount): bool;

    /**
     * @throws LimitExceeded
     */
    public function assertWithinLimit(string $key, int $currentCount): void;

    public function enableModuleForTenant(
        int|string $tenantId,
        string $module,
        ?string $actor = null,
        ?string $source = null,
    ): void;

    public function disableModuleForTenant(
        int|string $tenantId,
        string $module,
        ?string $actor = null,
        ?string $source = null,
    ): void;

    public function resetModuleForTenant(
        int|string $tenantId,
        string $module,
        ?string $actor = null,
        ?string $source = null,
    ): void;

    /**
     * @param  list<AddonSlug|string>  $addons
     */
    public function assignPlanForTenant(
        int|string $tenantId,
        PlanSlug|string $plan,
        array $addons = [],
        ?string $actor = null,
        ?string $source = null,
    ): void;

    /**
     * @param  list<AddonSlug|string>  $addons
     */
    public function setAddonsForTenant(
        int|string $tenantId,
        array $addons,
        ?string $actor = null,
        ?string $source = null,
    ): void;

    public function setLimitOverrideForTenant(
        int|string $tenantId,
        string $key,
        ?int $limit,
        ?string $actor = null,
        ?string $source = null,
    ): void;

    public function clearLimitOverrideForTenant(
        int|string $tenantId,
        string $key,
        ?string $actor = null,
        ?string $source = null,
    ): void;

    public function setFeatureOverrideForTenant(
        int|string $tenantId,
        string $feature,
        bool $enabled,
        ?string $actor = null,
        ?string $source = null,
    ): void;

    public function clearFeatureOverrideForTenant(
        int|string $tenantId,
        string $feature,
        ?string $actor = null,
        ?string $source = null,
    ): void;

    public function currentPlan(): ?PlanData;

    /**
     * @return list<string>
     */
    public function activeAddons(): array;

    /**
     * @return list<string>
     */
    public function enabledModules(): array;

    /**
     * @return array<string, bool>
     */
    public function moduleOverridesFor(int|string $tenantId): array;

    public function forget(int|string|null $tenantId = null): void;
}

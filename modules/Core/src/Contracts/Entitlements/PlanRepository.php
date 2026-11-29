<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Entitlements;

interface PlanRepository
{
    public function find(PlanSlug|string $slug): ?PlanData;

    public function get(PlanSlug|string $slug): PlanData;

    /**
     * @return list<PlanData>
     */
    public function all(): array;

    /**
     * @return list<PlanData>
     */
    public function public(): array;

    public function findAddon(AddonSlug|string $slug): ?AddonData;

    public function getAddon(AddonSlug|string $slug): AddonData;

    /**
     * @return list<AddonData>
     */
    public function allAddons(): array;
}

<?php

declare(strict_types=1);

namespace FountainTrade\Core\Entitlements;

use FountainTrade\Core\Contracts\Entitlements\AddonData;
use FountainTrade\Core\Contracts\Entitlements\AddonNotFound;
use FountainTrade\Core\Contracts\Entitlements\AddonSlug;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Models\Addon;
use FountainTrade\Core\Models\Plan;

final readonly class EloquentPlanRepository implements PlanRepository
{
    public function find(PlanSlug|string $slug): ?PlanData
    {
        $normalized = $slug instanceof PlanSlug ? $slug->value : strtolower(trim($slug));

        if ($normalized === '') {
            return null;
        }

        $plan = Plan::query()->where('slug', $normalized)->first();

        return $plan?->toData();
    }

    public function get(PlanSlug|string $slug): PlanData
    {
        $key = $slug instanceof PlanSlug ? $slug->value : $slug;

        return $this->find($slug) ?? throw PlanNotFound::slug($key);
    }

    public function all(): array
    {
        return array_values(
            Plan::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(static fn (Plan $plan): PlanData => $plan->toData())
                ->all(),
        );
    }

    public function public(): array
    {
        return array_values(
            Plan::query()
                ->where('is_public', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(static fn (Plan $plan): PlanData => $plan->toData())
                ->all(),
        );
    }

    public function findAddon(AddonSlug|string $slug): ?AddonData
    {
        $normalized = $slug instanceof AddonSlug ? $slug->value : strtolower(trim($slug));

        if ($normalized === '') {
            return null;
        }

        $addon = Addon::query()->where('slug', $normalized)->first();

        return $addon?->toData();
    }

    public function getAddon(AddonSlug|string $slug): AddonData
    {
        $key = $slug instanceof AddonSlug ? $slug->value : $slug;

        return $this->findAddon($slug) ?? throw AddonNotFound::slug($key);
    }

    public function allAddons(): array
    {
        return array_values(
            Addon::query()
                ->orderBy('slug')
                ->get()
                ->map(static fn (Addon $addon): AddonData => $addon->toData())
                ->all(),
        );
    }
}

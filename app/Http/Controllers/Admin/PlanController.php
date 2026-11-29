<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use FountainTrade\Core\Models\Addon;
use FountainTrade\Core\Models\Plan;
use Inertia\Inertia;
use Inertia\Response;

final class PlanController
{
    public function __invoke(): Response
    {
        return Inertia::render('admin/plans/Index', [
            'plans' => Plan::query()->orderBy('sort_order')->get()->map(static fn (Plan $plan): array => [
                'slug' => $plan->slug,
                'name' => $plan->name_hu,
                'description' => $plan->description_hu,
                'is_public' => $plan->is_public,
                'prices' => $plan->prices,
                'limits' => $plan->default_limits,
                'modules' => $plan->default_modules,
                'features' => $plan->default_features,
            ])->all(),
            'addons' => Addon::query()->orderBy('slug')->get()->map(static fn (Addon $addon): array => [
                'slug' => $addon->slug,
                'name' => $addon->name_hu,
                'limits' => $addon->default_limits,
            ])->all(),
        ]);
    }
}

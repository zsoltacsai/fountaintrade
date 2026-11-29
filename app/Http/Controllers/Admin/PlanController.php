<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use FountainTrade\Core\Contracts\Entitlements\AddonData;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Money\Money;
use Inertia\Inertia;
use Inertia\Response;

final readonly class PlanController
{
    public function __construct(private PlanRepository $plans) {}

    public function __invoke(): Response
    {
        $plans = array_map(static fn (PlanData $plan): array => [
            'slug' => $plan->slug,
            'name' => $plan->nameHu,
            'description' => $plan->descriptionHu,
            'is_public' => $plan->isPublic,
            'prices' => self::prices($plan->prices),
            'limits' => $plan->defaultLimits,
            'modules' => $plan->defaultModules,
            'features' => $plan->defaultFeatures,
        ], $this->plans->all());

        $addons = array_map(static fn (AddonData $addon): array => [
            'slug' => $addon->slug,
            'name' => $addon->nameHu,
            'limits' => $addon->limitBonuses,
        ], $this->plans->allAddons());

        return Inertia::render('admin/plans/Index', [
            'plans' => $plans,
            'addons' => $addons,
        ]);
    }

    /**
     * @param  array<string, Money>  $prices
     * @return array<string, int>
     */
    private static function prices(array $prices): array
    {
        $serialized = [];

        foreach ($prices as $currency => $money) {
            $serialized[(string) $currency] = $money->minorAmount();
        }

        return $serialized;
    }
}

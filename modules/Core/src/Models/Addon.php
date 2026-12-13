<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use FountainTrade\Core\Contracts\Entitlements\AddonData;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $name_hu
 * @property string $name_en
 * @property string $description_hu
 * @property string $description_en
 * @property array<string, int> $prices
 * @property list<string> $modules
 * @property list<string> $features
 * @property array<string, int> $limit_bonuses
 * @property array<string, array<string, int|null>> $plan_limits
 * @property list<string>|null $eligible_plans
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'slug',
    'name_hu',
    'name_en',
    'description_hu',
    'description_en',
    'prices',
    'modules',
    'features',
    'limit_bonuses',
    'plan_limits',
    'eligible_plans',
])]
final class Addon extends Model
{
    protected $table = 'core_addons';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prices' => 'array',
            'modules' => 'array',
            'features' => 'array',
            'limit_bonuses' => 'array',
            'plan_limits' => 'array',
            'eligible_plans' => 'array',
        ];
    }

    public function toData(): AddonData
    {
        $prices = [];

        foreach ($this->prices as $currency => $minor) {
            $prices[strtoupper($currency)] = Money::ofMinor($minor, $currency);
        }

        return new AddonData(
            id: (int) $this->id,
            slug: $this->slug,
            nameHu: $this->name_hu,
            nameEn: $this->name_en,
            descriptionHu: $this->description_hu,
            descriptionEn: $this->description_en,
            prices: $prices,
            modules: $this->modules,
            features: $this->features,
            limitBonuses: $this->limit_bonuses,
            planLimits: $this->plan_limits,
            eligiblePlans: $this->eligible_plans,
        );
    }
}

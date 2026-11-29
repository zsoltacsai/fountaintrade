<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use FountainTrade\Core\Contracts\Entitlements\PlanData;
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
 * @property bool $is_public
 * @property int $sort_order
 * @property array<string, int> $prices
 * @property array<string, int|null> $default_limits
 * @property list<string> $default_modules
 * @property list<string> $default_features
 * @property list<string> $included_addons
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'slug',
    'name_hu',
    'name_en',
    'description_hu',
    'description_en',
    'is_public',
    'sort_order',
    'prices',
    'default_limits',
    'default_modules',
    'default_features',
    'included_addons',
])]
final class Plan extends Model
{
    protected $table = 'core_plans';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'sort_order' => 'integer',
            'prices' => 'array',
            'default_limits' => 'array',
            'default_modules' => 'array',
            'default_features' => 'array',
            'included_addons' => 'array',
        ];
    }

    public function toData(): PlanData
    {
        $prices = [];

        foreach ($this->prices as $currency => $minor) {
            $prices[strtoupper($currency)] = Money::ofMinor($minor, $currency);
        }

        return new PlanData(
            id: (int) $this->id,
            slug: $this->slug,
            nameHu: $this->name_hu,
            nameEn: $this->name_en,
            descriptionHu: $this->description_hu,
            descriptionEn: $this->description_en,
            isPublic: $this->is_public,
            sortOrder: $this->sort_order,
            prices: $prices,
            defaultLimits: $this->default_limits,
            defaultModules: $this->default_modules,
            defaultFeatures: $this->default_features,
            includedAddons: $this->included_addons,
        );
    }
}

<?php

declare(strict_types=1);

namespace FountainTrade\Core\Database\Seeders;

use FountainTrade\Core\Contracts\Entitlements\AddonSlug;
use FountainTrade\Core\Contracts\Entitlements\PlanSlug;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Models\Addon;
use FountainTrade\Core\Models\Plan;
use Illuminate\Database\Seeder;

final class PlanSeeder extends Seeder
{
    private const array START_MODULES = [
        'core',
        'pos',
        'catalog',
        'inventory',
        'import',
        'customers',
        'invoicing',
        'reports',
    ];

    private const array BUSINESS_ONLY_MODULES = [
        'loyalty',
        'discounts',
        'purchasing',
        'manufacturing',
        'cash-management',
        'invoicing-nav-incoming',
        'channels',
        'channels-woocommerce',
        'exchange-rates',
        'backup',
    ];

    private const array PREMIUM_ONLY_MODULES = [
        'api',
    ];

    private const array START_FEATURES = [
        'pos.offline',
        'pos.receipt',
        'pos.returns',
        'pos.daily-closing',
        'catalog.labels',
        'catalog.import',
        'invoicing.single-provider',
        'reports.basic',
        'reports.csv-export',
    ];

    private const array BUSINESS_ONLY_FEATURES = [
        'loyalty.points',
        'loyalty.coupons',
        'loyalty.gift-cards',
        'discounts.coupons',
        'purchasing.orders',
        'purchasing.suggestions',
        'cash-management.sessions',
        'pos.cash-management',
        'invoicing-nav-incoming.sync',
        'channels-woocommerce.sync',
        'exchange-rates.multi-currency',
        'pos.multi-currency',
        'catalog.multi-currency',
        'reports.advanced',
        'reports.forecast',
        'reports.margin',
        'backup.cloud',
    ];

    public function run(): void
    {
        foreach (self::plans() as $plan) {
            Plan::query()->firstOrCreate(
                ['slug' => $plan['slug']],
                $plan,
            );
        }

        foreach (self::addons() as $addon) {
            Addon::query()->firstOrCreate(
                ['slug' => $addon['slug']],
                $addon,
            );
        }
    }

    /**
     * @return list<array{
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
     * }>
     */
    public static function plans(): array
    {
        $businessModules = [...self::START_MODULES, ...self::BUSINESS_ONLY_MODULES];
        $premiumModules = [...$businessModules, ...self::PREMIUM_ONLY_MODULES];
        $businessFeatures = [...self::START_FEATURES, ...self::BUSINESS_ONLY_FEATURES];

        return [
            [
                'slug' => PlanSlug::Start->value,
                'name_hu' => 'Start',
                'name_en' => 'Start',
                'description_hu' => 'Egy kisbolt, egy kassza.',
                'description_en' => 'One small shop, one register.',
                'is_public' => true,
                'sort_order' => 1,
                'prices' => self::minorPrices('3990', '10.90', '9.90', '11.90'),
                'default_limits' => [
                    'locations' => 1,
                    'registers' => 1,
                    'users' => 2,
                    'products' => 2000,
                    'storage_mb' => 2048,
                ],
                'default_modules' => self::START_MODULES,
                'default_features' => self::START_FEATURES,
                'included_addons' => [],
            ],
            [
                'slug' => PlanSlug::Business->value,
                'name_hu' => 'Üzlet',
                'name_en' => 'Business',
                'description_hu' => 'Több telephely, webshop.',
                'description_en' => 'Multiple locations, webshop.',
                'is_public' => true,
                'sort_order' => 2,
                'prices' => self::minorPrices('7990', '19.90', '17.90', '21.90'),
                'default_limits' => [
                    'locations' => 3,
                    'registers' => 3,
                    'users' => 10,
                    'products' => 20000,
                    'storage_mb' => 5120,
                ],
                'default_modules' => $businessModules,
                'default_features' => $businessFeatures,
                'included_addons' => [],
            ],
            [
                'slug' => PlanSlug::Premium->value,
                'name_hu' => 'Prémium',
                'name_en' => 'Premium',
                'description_hu' => 'Lánc, nagy forgalom.',
                'description_en' => 'Retail chain, high volume.',
                'is_public' => true,
                'sort_order' => 3,
                'prices' => self::minorPrices('14990', '39.90', '34.90', '42.90'),
                'default_limits' => [
                    'locations' => 10,
                    'registers' => 15,
                    'users' => 50,
                    'products' => 100000,
                    'storage_mb' => 20480,
                ],
                'default_modules' => $premiumModules,
                'default_features' => [...$businessFeatures, 'api.access', 'core.custom-roles', 'support.priority'],
                'included_addons' => [],
            ],
            [
                'slug' => PlanSlug::Friend->value,
                'name_hu' => 'Barát',
                'name_en' => 'Friend',
                'description_hu' => 'Csak kóddal hívható elő.',
                'description_en' => 'Available by invite code only.',
                'is_public' => false,
                'sort_order' => 4,
                'prices' => self::minorPrices('0', '0.00', '0.00', '0.00'),
                'default_limits' => [
                    'locations' => 100,
                    'registers' => 100,
                    'users' => 500,
                    'products' => 1000000,
                    'storage_mb' => 20480,
                ],
                'default_modules' => $premiumModules,
                'default_features' => [...$businessFeatures, 'api.access', 'core.custom-roles'],
                'included_addons' => [AddonSlug::Marketplace->value, AddonSlug::Ai->value],
            ],
        ];
    }

    /**
     * @return list<array{
     *     slug: string,
     *     name_hu: string,
     *     name_en: string,
     *     description_hu: string,
     *     description_en: string,
     *     prices: array<string, int>,
     *     modules: list<string>,
     *     features: list<string>,
     *     limit_bonuses: array<string, int>,
     *     plan_limits: array<string, array<string, int|null>>
     * }>
     */
    public static function addons(): array
    {
        return [
            [
                'slug' => AddonSlug::Marketplace->value,
                'name_hu' => 'Marketplace',
                'name_en' => 'Marketplace',
                'description_hu' => 'Árukereső, Pepita, eMAG, Allegro, foodora és piactér csatornák.',
                'description_en' => 'Marketplace channels and order synchronisation.',
                'prices' => self::minorPrices('1000', '3.00', '3.00', '3.00'),
                'modules' => ['marketplace'],
                'features' => ['marketplace.sync', 'marketplace.orders'],
                'limit_bonuses' => [
                    'storage_mb' => 3072,
                ],
                'plan_limits' => [
                    PlanSlug::Start->value => [
                        'marketplace_channels' => 2,
                        'marketplace_monthly_orders' => 300,
                    ],
                    PlanSlug::Business->value => [
                        'marketplace_channels' => 5,
                        'marketplace_monthly_orders' => 2000,
                    ],
                    PlanSlug::Premium->value => [
                        'marketplace_channels' => null,
                        'marketplace_monthly_orders' => 10000,
                    ],
                    PlanSlug::Friend->value => [
                        'marketplace_channels' => null,
                        'marketplace_monthly_orders' => 10000,
                    ],
                ],
            ],
            [
                'slug' => AddonSlug::Ai->value,
                'name_hu' => 'AI',
                'name_en' => 'AI',
                'description_hu' => 'Napi intelligencia, beszerzési javaslatok és Copilot.',
                'description_en' => 'Daily intelligence, purchasing suggestions and Copilot.',
                'prices' => self::minorPrices('1000', '3.00', '3.00', '3.00'),
                'modules' => ['ai'],
                'features' => ['ai.copilot', 'ai.daily-insights', 'ai.purchasing-suggestions'],
                'limit_bonuses' => [],
                'plan_limits' => [
                    PlanSlug::Start->value => ['ai_monthly_budget_cents' => 150],
                    PlanSlug::Business->value => ['ai_monthly_budget_cents' => 150],
                    PlanSlug::Premium->value => ['ai_monthly_budget_cents' => 150],
                    PlanSlug::Friend->value => ['ai_monthly_budget_cents' => 500],
                ],
            ],
        ];
    }

    /**
     * @return array<string, int>
     */
    private static function minorPrices(string $huf, string $eur, string $gbp, string $usd): array
    {
        return [
            'HUF' => Money::ofMajor($huf, 'HUF')->minorAmount(),
            'EUR' => Money::ofMajor($eur, 'EUR')->minorAmount(),
            'GBP' => Money::ofMajor($gbp, 'GBP')->minorAmount(),
            'USD' => Money::ofMajor($usd, 'USD')->minorAmount(),
        ];
    }
}

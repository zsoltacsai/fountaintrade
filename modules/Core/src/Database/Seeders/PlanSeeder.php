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
        'invoicing-own',
        'invoicing-hu',
        'invoicing-us',
        'invoicing-uk',
        'reports',
        'receipt-data',
    ];

    private const array BUSINESS_ONLY_MODULES = [
        'loyalty',
        'discounts',
        'purchasing',
        'cash-management',
        'invoicing-nav-incoming',
        'channels',
        'channels-woocommerce',
        'exchange-rates',
        'backup',
    ];

    private const array PREMIUM_ONLY_MODULES = [
        'manufacturing',
        'api',
    ];

    private const array NOT_STARTER = [
        'start',
        'business',
        'premium',
        'enterprise',
        'friend',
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
                'slug' => PlanSlug::Starter->value,
                'name_hu' => 'Kezdő',
                'name_en' => 'Starter',
                'description_hu' => 'Egy felhasználó, egy telephely, egy webshop-csatorna.',
                'description_en' => 'One user, one location, one webshop channel.',
                'is_public' => true,
                'sort_order' => 1,
                'prices' => self::minorPrices('5990', '16.90', '13.90', '17.90'),
                'default_limits' => [
                    'locations' => 1,
                    'registers' => 1,
                    'users' => 1,
                    'products' => 500,
                    'storage_mb' => 2048,
                    'orders_per_month' => 100,
                    'webshop_channels' => 1,
                    'ai_requests_per_month' => 0,
                    'own_invoices_per_month' => 50,
                    'invoice_emails_per_month' => 50,
                    'channels.sync-interval' => 15,
                ],
                'default_modules' => [...self::START_MODULES, 'channels', 'channels-woocommerce'],
                'default_features' => [...self::START_FEATURES, 'channels-woocommerce.sync'],
                'included_addons' => [],
            ],
            [
                'slug' => PlanSlug::Start->value,
                'name_hu' => 'Start',
                'name_en' => 'Start',
                'description_hu' => 'Egy kisbolt, egy kassza.',
                'description_en' => 'One small shop, one register.',
                'is_public' => false,
                'sort_order' => 9,
                'prices' => self::minorPrices('3990', '10.90', '9.90', '11.90'),
                'default_limits' => [
                    'locations' => 1,
                    'registers' => 1,
                    'users' => 2,
                    'products' => 2000,
                    'storage_mb' => 2048,
                    'orders_per_month' => null,
                    'webshop_channels' => 0,
                    'ai_requests_per_month' => 0,
                    'own_invoices_per_month' => 50,
                    'invoice_emails_per_month' => 50,
                    'channels.sync-interval' => 15,
                ],
                'default_modules' => self::START_MODULES,
                'default_features' => self::START_FEATURES,
                'included_addons' => [],
            ],
            [
                'slug' => PlanSlug::Business->value,
                'name_hu' => 'Üzlet',
                'name_en' => 'Business',
                'description_hu' => 'Készlet, beszerzés, értékesítés és egy webshop-csatorna.',
                'description_en' => 'Stock, purchasing, sales and one webshop channel.',
                'is_public' => true,
                'sort_order' => 2,
                'prices' => self::minorPrices('12990', '34.90', '29.90', '37.90'),
                'default_limits' => [
                    'locations' => 1,
                    'registers' => 3,
                    'users' => 3,
                    'products' => 1500,
                    'storage_mb' => 5120,
                    'orders_per_month' => 1000,
                    'webshop_channels' => 1,
                    'ai_requests_per_month' => 100,
                    'own_invoices_per_month' => 100,
                    'invoice_emails_per_month' => 100,
                    'channels.sync-interval' => 5,
                ],
                'default_modules' => $businessModules,
                'default_features' => $businessFeatures,
                'included_addons' => [],
            ],
            [
                'slug' => PlanSlug::Premium->value,
                'name_hu' => 'Prémium',
                'name_en' => 'Premium',
                'description_hu' => 'Az Üzlet és a Gyártás, három telephely, prioritásos támogatás.',
                'description_en' => 'Business plus Manufacturing, three locations, priority support.',
                'is_public' => true,
                'sort_order' => 3,
                'prices' => self::minorPrices('24990', '67.90', '57.90', '72.90'),
                'default_limits' => [
                    'locations' => 3,
                    'registers' => 15,
                    'users' => 10,
                    'products' => null,
                    'storage_mb' => 20480,
                    'orders_per_month' => 5000,
                    'webshop_channels' => 3,
                    'ai_requests_per_month' => 500,
                    'own_invoices_per_month' => 500,
                    'invoice_emails_per_month' => 500,
                    'channels.sync-interval' => 5,
                ],
                'default_modules' => $premiumModules,
                'default_features' => [...$businessFeatures, 'api.access', 'core.custom-roles', 'support.priority'],
                'included_addons' => [],
            ],
            [
                'slug' => PlanSlug::Enterprise->value,
                'name_hu' => 'Vállalati',
                'name_en' => 'Enterprise',
                'description_hu' => 'Egyedi ajánlat, SLA.',
                'description_en' => 'Custom quote, SLA.',
                'is_public' => false,
                'sort_order' => 4,
                'prices' => self::minorPrices('0', '0.00', '0.00', '0.00'),
                'default_limits' => [
                    'locations' => null,
                    'registers' => null,
                    'users' => null,
                    'products' => null,
                    'storage_mb' => null,
                    'orders_per_month' => null,
                    'webshop_channels' => null,
                    'ai_requests_per_month' => null,
                    'own_invoices_per_month' => null,
                    'invoice_emails_per_month' => null,
                    'channels.sync-interval' => 5,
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
                'sort_order' => 5,
                'prices' => self::minorPrices('0', '0.00', '0.00', '0.00'),
                'default_limits' => [
                    'locations' => 100,
                    'registers' => 100,
                    'users' => 500,
                    'products' => 1000000,
                    'storage_mb' => 20480,
                    'orders_per_month' => null,
                    'webshop_channels' => null,
                    'ai_requests_per_month' => null,
                    'own_invoices_per_month' => null,
                    'invoice_emails_per_month' => null,
                    'channels.sync-interval' => 5,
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
     *     plan_limits: array<string, array<string, int|null>>,
     *     eligible_plans: list<string>|null
     * }>
     */
    public static function addons(): array
    {
        return [
            [
                'slug' => AddonSlug::Manufacturing->value,
                'name_hu' => 'Gyártás',
                'name_en' => 'Manufacturing',
                'description_hu' => 'Alapanyag-lista, gyártási megrendelés, befejezés és költség.',
                'description_en' => 'Bills of materials, production orders, completion and cost.',
                'prices' => self::minorPrices('6990', '19.00', '16.00', '21.00'),
                'modules' => ['manufacturing'],
                'features' => [],
                'limit_bonuses' => [],
                'plan_limits' => [],
                'eligible_plans' => [PlanSlug::Business->value],
            ],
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
                    PlanSlug::Starter->value => [
                        'marketplace_channels' => 0,
                        'marketplace_monthly_orders' => 0,
                    ],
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
                    PlanSlug::Enterprise->value => [
                        'marketplace_channels' => null,
                        'marketplace_monthly_orders' => null,
                    ],
                    PlanSlug::Friend->value => [
                        'marketplace_channels' => null,
                        'marketplace_monthly_orders' => 10000,
                    ],
                ],
                'eligible_plans' => self::NOT_STARTER,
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
                    PlanSlug::Enterprise->value => ['ai_monthly_budget_cents' => 500],
                    PlanSlug::Friend->value => ['ai_monthly_budget_cents' => 500],
                ],
                'eligible_plans' => self::NOT_STARTER,
            ],
            self::extraAddon(AddonSlug::ExtraUser, 'Extra felhasználó', 'Extra user', 'Egy további felhasználó.', 'One additional user.', self::minorPrices('2490', '7.00', '6.00', '7.00'), ['users' => 1], [PlanSlug::Business->value, PlanSlug::Premium->value]),
            self::extraAddon(AddonSlug::ExtraLocation, 'Extra telephely', 'Extra location', 'Egy további telephely.', 'One additional location.', self::minorPrices('2990', '8.00', '7.00', '9.00'), ['locations' => 1], [PlanSlug::Starter->value, PlanSlug::Business->value, PlanSlug::Premium->value]),
            self::extraAddon(AddonSlug::ExtraChannel, 'Extra csatorna', 'Extra channel', 'Egy további webshop-csatorna.', 'One additional webshop channel.', self::minorPrices('2990', '8.00', '7.00', '9.00'), ['webshop_channels' => 1], [PlanSlug::Business->value, PlanSlug::Premium->value]),
            self::extraAddon(AddonSlug::AiPack, 'AI-csomag', 'AI pack', 'Havi további 1 000 AI-kérés.', '1,000 additional AI requests per month.', self::minorPrices('4990', '13.00', '11.00', '15.00'), ['ai_requests_per_month' => 1000], [PlanSlug::Business->value, PlanSlug::Premium->value]),
        ];
    }

    /**
     * @param  array<string, int>  $prices
     * @param  array<string, int>  $limitBonuses
     * @param  list<string>  $eligiblePlans
     * @return array{slug: string, name_hu: string, name_en: string, description_hu: string, description_en: string, prices: array<string, int>, modules: list<string>, features: list<string>, limit_bonuses: array<string, int>, plan_limits: array<string, array<string, int|null>>, eligible_plans: list<string>|null}
     */
    private static function extraAddon(AddonSlug $slug, string $nameHu, string $nameEn, string $descriptionHu, string $descriptionEn, array $prices, array $limitBonuses, array $eligiblePlans): array
    {
        return [
            'slug' => $slug->value,
            'name_hu' => $nameHu,
            'name_en' => $nameEn,
            'description_hu' => $descriptionHu,
            'description_en' => $descriptionEn,
            'prices' => $prices,
            'modules' => [],
            'features' => [],
            'limit_bonuses' => $limitBonuses,
            'plan_limits' => [],
            'eligible_plans' => $eligiblePlans,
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

<?php

declare(strict_types=1);

use FountainTrade\Core\Database\Seeders\PlanSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array PRICES = [
        'business' => ['HUF' => 12990, 'EUR' => 3490, 'GBP' => 2990, 'USD' => 3790],
        'premium' => ['HUF' => 24990, 'EUR' => 6790, 'GBP' => 5790, 'USD' => 7290],
    ];

    private const array PREVIOUS_PRICES = [
        'business' => ['HUF' => 7990, 'EUR' => 1990, 'GBP' => 1790, 'USD' => 2190],
        'premium' => ['HUF' => 14990, 'EUR' => 3990, 'GBP' => 3490, 'USD' => 4290],
    ];

    private const array LIMITS = [
        'business' => ['locations' => 1, 'users' => 3, 'products' => 1500],
        'premium' => ['locations' => 3, 'users' => 10, 'products' => null],
    ];

    private const array PREVIOUS_LIMITS = [
        'business' => ['locations' => 3, 'users' => 10, 'products' => 20000],
        'premium' => ['locations' => 10, 'users' => 50, 'products' => 100000],
    ];

    private const array SORT_ORDER = ['business' => 2, 'premium' => 3];

    /**
     * Forward-protecting migration: tenants already assigned to the Business or Premium plan keep the
     * limits and the Manufacturing module they had (tenant limit overrides and the Manufacturing add-on),
     * so the D29 plan definition only applies to new subscribers. down() restores the previous plan
     * rows; the per-tenant protections are kept, because they cannot be told apart from admin overrides.
     */
    public function up(): void
    {
        if (! DB::table('core_plans')->exists()) {
            return;
        }

        (new PlanSeeder)->run();

        foreach (self::PRICES as $slug => $prices) {
            $plan = DB::table('core_plans')->where('slug', $slug)->first(['id', 'default_limits', 'default_modules']);

            if ($plan === null) {
                continue;
            }

            $previousLimits = self::decode($plan->default_limits);
            $this->protectExistingTenants($slug, (int) $plan->id, $previousLimits);

            $modules = self::decode($plan->default_modules);
            $modules = $slug === 'business'
                ? array_values(array_diff($modules, ['manufacturing']))
                : array_values(array_unique([...$modules, 'manufacturing']));

            DB::table('core_plans')->where('id', $plan->id)->update([
                'prices' => json_encode($prices, JSON_THROW_ON_ERROR),
                'default_limits' => json_encode(array_replace($previousLimits, self::LIMITS[$slug]), JSON_THROW_ON_ERROR),
                'default_modules' => json_encode($modules, JSON_THROW_ON_ERROR),
                'sort_order' => self::SORT_ORDER[$slug],
            ]);
        }

        DB::table('core_plans')->where('slug', 'start')->update(['is_public' => false, 'sort_order' => 9]);
    }

    public function down(): void
    {
        foreach (self::PREVIOUS_PRICES as $slug => $prices) {
            $plan = DB::table('core_plans')->where('slug', $slug)->first(['id', 'default_limits', 'default_modules']);

            if ($plan === null) {
                continue;
            }

            $modules = array_values(array_unique([...self::decode($plan->default_modules), 'manufacturing']));

            DB::table('core_plans')->where('id', $plan->id)->update([
                'prices' => json_encode($prices, JSON_THROW_ON_ERROR),
                'default_limits' => json_encode(array_replace(self::decode($plan->default_limits), self::PREVIOUS_LIMITS[$slug]), JSON_THROW_ON_ERROR),
                'default_modules' => json_encode($modules, JSON_THROW_ON_ERROR),
            ]);
        }

        DB::table('core_plans')->where('slug', 'start')->update(['is_public' => true, 'sort_order' => 1]);
    }

    /**
     * @param  array<array-key, mixed>  $previousLimits
     */
    private function protectExistingTenants(string $slug, int $planId, array $previousLimits): void
    {
        $protected = [];

        foreach (self::LIMITS[$slug] as $key => $new) {
            $old = $previousLimits[$key] ?? null;

            if ($new !== null && ($old === null || $old > $new)) {
                $protected[$key] = $old;
            }
        }

        foreach (DB::table('core_tenant_entitlements')->where('plan_id', $planId)->get(['id', 'addons', 'limit_overrides']) as $entitlement) {
            $overrides = array_replace($protected, self::decode($entitlement->limit_overrides));
            $addons = self::decode($entitlement->addons);

            if ($slug === 'business' && ! in_array('manufacturing', $addons, true)) {
                $addons[] = 'manufacturing';
            }

            DB::table('core_tenant_entitlements')->where('id', $entitlement->id)->update([
                'limit_overrides' => $overrides === [] ? null : json_encode($overrides, JSON_THROW_ON_ERROR),
                'addons' => json_encode(array_values($addons), JSON_THROW_ON_ERROR),
            ]);
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function decode(mixed $json): array
    {
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? $decoded : [];
    }
};

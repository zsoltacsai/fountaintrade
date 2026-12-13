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

    private const array LIMITS = [
        'business' => ['locations' => 1, 'users' => 3, 'products' => 1500],
        'premium' => ['locations' => 3, 'users' => 10, 'products' => null],
    ];

    public function up(): void
    {
        foreach (self::PRICES as $slug => $prices) {
            $plan = DB::table('core_plans')->where('slug', $slug)->first(['id', 'default_limits', 'default_modules']);

            if ($plan === null) {
                continue;
            }

            $limits = array_replace(self::decode($plan->default_limits), self::LIMITS[$slug]);
            $modules = self::decode($plan->default_modules);

            $modules = $slug === 'business'
                ? array_values(array_diff($modules, ['manufacturing']))
                : array_values(array_unique([...$modules, 'manufacturing']));

            DB::table('core_plans')->where('id', $plan->id)->update([
                'prices' => json_encode($prices, JSON_THROW_ON_ERROR),
                'default_limits' => json_encode($limits, JSON_THROW_ON_ERROR),
                'default_modules' => json_encode($modules, JSON_THROW_ON_ERROR),
                'sort_order' => $slug === 'business' ? 2 : 3,
            ]);
        }

        DB::table('core_plans')->where('slug', 'start')->update(['is_public' => false, 'sort_order' => 9]);

        if (DB::table('core_plans')->exists()) {
            (new PlanSeeder)->run();
        }
    }

    public function down(): void {}

    /**
     * @return array<array-key, mixed>
     */
    private static function decode(mixed $json): array
    {
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? $decoded : [];
    }
};

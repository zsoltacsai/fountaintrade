<?php

declare(strict_types=1);

use FountainTrade\Core\Entitlements\EntitlementCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string MODULE = 'invoicing-nav-incoming';

    private const array PLANS = ['business', 'premium', 'enterprise', 'friend'];

    /**
     * Gives the incoming invoice module to the standard plan rows that carry it in the seeder (Business and
     * above): other plan rows (starter, custom, comped) and every tenant entitlement row are never read or
     * written. Re-runnable.
     */
    public function up(): void
    {
        foreach (self::PLANS as $slug) {
            $plan = DB::table('core_plans')->where('slug', $slug)->first(['id', 'default_modules']);

            if ($plan === null) {
                continue;
            }

            $current = json_decode((string) $plan->default_modules, true);

            if (! is_array($current) || in_array(self::MODULE, $current, true)) {
                continue;
            }

            DB::table('core_plans')->where('id', $plan->id)->update([
                'default_modules' => json_encode([...array_values($current), self::MODULE], JSON_THROW_ON_ERROR),
            ]);
        }

        app(EntitlementCache::class)->forgetCatalog();
    }

    public function down(): void {}
};

<?php

declare(strict_types=1);

use FountainTrade\Core\Entitlements\EntitlementCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string MODULE = 'receipt-data';

    public function up(): void
    {
        foreach (DB::table('core_plans')->get(['id', 'default_modules']) as $plan) {
            $modules = json_decode((string) $plan->default_modules, true);

            if (! is_array($modules) || in_array(self::MODULE, $modules, true)) {
                continue;
            }

            $modules[] = self::MODULE;

            DB::table('core_plans')->where('id', $plan->id)->update([
                'default_modules' => json_encode(array_values($modules), JSON_THROW_ON_ERROR),
            ]);
        }

        app(EntitlementCache::class)->forgetCatalog();
    }

    public function down(): void {}
};

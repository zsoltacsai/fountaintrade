<?php

declare(strict_types=1);

use FountainTrade\Core\Database\Seeders\PlanSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array ELIGIBLE = [
        'manufacturing' => ['business'],
        'marketplace' => ['start', 'business', 'premium', 'enterprise', 'friend'],
        'ai' => ['start', 'business', 'premium', 'enterprise', 'friend'],
    ];

    /**
     * Expand-only: a nullable column (null means every plan) and the eligibility of the existing add-ons.
     * Add-ons a workspace already holds are not touched; the rule applies to add-ons added afterwards.
     * Re-runnable: the column is added only when missing. down() drops the column and with it the stored
     * eligibility lists; they are not restorable, re-running up() writes the defaults of this migration.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('core_addons', 'eligible_plans')) {
            Schema::table('core_addons', function (Blueprint $table): void {
                $table->json('eligible_plans')->nullable()->after('plan_limits');
            });
        }

        foreach (self::ELIGIBLE as $slug => $plans) {
            DB::table('core_addons')->where('slug', $slug)->update(['eligible_plans' => json_encode($plans, JSON_THROW_ON_ERROR)]);
        }

        if (DB::table('core_plans')->exists()) {
            (new PlanSeeder)->run();
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('core_addons', 'eligible_plans')) {
            Schema::table('core_addons', function (Blueprint $table): void {
                $table->dropColumn('eligible_plans');
            });
        }
    }
};

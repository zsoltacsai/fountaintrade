<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array PLANS = ['business', 'premium', 'friend'];

    public function up(): void
    {
        foreach (DB::table('core_plans')->whereIn('slug', self::PLANS)->get(['id', 'default_modules']) as $plan) {
            $modules = json_decode((string) $plan->default_modules, true);

            if (! is_array($modules) || in_array('manufacturing', $modules, true)) {
                continue;
            }

            $modules[] = 'manufacturing';

            DB::table('core_plans')->where('id', $plan->id)->update([
                'default_modules' => json_encode(array_values($modules), JSON_THROW_ON_ERROR),
            ]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('core_plans')->whereIn('slug', self::PLANS)->get(['id', 'default_modules']) as $plan) {
            $modules = json_decode((string) $plan->default_modules, true);

            if (! is_array($modules)) {
                continue;
            }

            DB::table('core_plans')->where('id', $plan->id)->update([
                'default_modules' => json_encode(array_values(array_diff($modules, ['manufacturing'])), JSON_THROW_ON_ERROR),
            ]);
        }
    }
};

<?php

declare(strict_types=1);

use FountainTrade\Core\Entitlements\EntitlementCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array MODULES = ['invoicing-own', 'invoicing-hu', 'invoicing-us'];

    private const array LIMITS = [
        'starter' => ['own_invoices_per_month' => 50, 'invoice_emails_per_month' => 50],
        'start' => ['own_invoices_per_month' => 50, 'invoice_emails_per_month' => 50],
        'business' => ['own_invoices_per_month' => 100, 'invoice_emails_per_month' => 100],
        'premium' => ['own_invoices_per_month' => 500, 'invoice_emails_per_month' => 500],
        'enterprise' => ['own_invoices_per_month' => null, 'invoice_emails_per_month' => null],
        'friend' => ['own_invoices_per_month' => null, 'invoice_emails_per_month' => null],
    ];

    /**
     * Gives the own invoicer modules and the monthly quota keys to the standard plan rows only: other plan
     * rows (custom, comped) and every tenant entitlement row are never read or written. Limit values that
     * are already set (including null for unlimited) are kept; only absent keys are added. Re-runnable.
     */
    public function up(): void
    {
        foreach (self::LIMITS as $slug => $limits) {
            $plan = DB::table('core_plans')->where('slug', $slug)->first(['id', 'default_limits', 'default_modules']);

            if ($plan === null) {
                continue;
            }

            $currentModules = self::decode($plan->default_modules);
            $currentLimits = self::decode($plan->default_limits);

            if ($currentModules === null || $currentLimits === null) {
                continue;
            }

            $modules = array_values(array_unique([...$currentModules, ...self::MODULES]));
            $mergedLimits = $currentLimits + $limits;

            if ($modules === array_values($currentModules) && $mergedLimits === $currentLimits) {
                continue;
            }

            DB::table('core_plans')->where('id', $plan->id)->update([
                'default_modules' => json_encode($modules, JSON_THROW_ON_ERROR),
                'default_limits' => json_encode($mergedLimits, JSON_THROW_ON_ERROR),
            ]);
        }

        app(EntitlementCache::class)->forgetCatalog();
    }

    public function down(): void {}

    /**
     * @return array<array-key, mixed>|null
     */
    private static function decode(mixed $json): ?array
    {
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? $decoded : null;
    }
};

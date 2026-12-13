<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array LIMITS = [
        'starter' => ['orders_per_month' => 100, 'webshop_channels' => 1, 'ai_requests_per_month' => 0, 'own_invoices_per_month' => 50, 'invoice_emails_per_month' => 50, 'channels.sync-interval' => 15],
        'start' => ['orders_per_month' => null, 'webshop_channels' => 0, 'ai_requests_per_month' => 0, 'own_invoices_per_month' => 50, 'invoice_emails_per_month' => 50, 'channels.sync-interval' => 15],
        'business' => ['orders_per_month' => 1000, 'webshop_channels' => 1, 'ai_requests_per_month' => 100, 'own_invoices_per_month' => 100, 'invoice_emails_per_month' => 100, 'channels.sync-interval' => 5],
        'premium' => ['orders_per_month' => 5000, 'webshop_channels' => 3, 'ai_requests_per_month' => 500, 'own_invoices_per_month' => 500, 'invoice_emails_per_month' => 500, 'channels.sync-interval' => 5],
        'enterprise' => ['orders_per_month' => null, 'webshop_channels' => null, 'ai_requests_per_month' => null, 'own_invoices_per_month' => null, 'invoice_emails_per_month' => null, 'channels.sync-interval' => 5],
        'friend' => ['orders_per_month' => null, 'webshop_channels' => null, 'ai_requests_per_month' => null, 'own_invoices_per_month' => null, 'invoice_emails_per_month' => null, 'channels.sync-interval' => 5],
    ];

    /**
     * Adds the limit keys that are missing from existing plan rows; values already set are kept.
     * down() removes only keys that still hold the value this migration would have written, so values an admin set are kept.
     */
    public function up(): void
    {
        foreach (self::LIMITS as $slug => $keys) {
            $plan = DB::table('core_plans')->where('slug', $slug)->first(['id', 'default_limits']);

            if ($plan === null) {
                continue;
            }

            DB::table('core_plans')->where('id', $plan->id)->update([
                'default_limits' => json_encode(self::decode($plan->default_limits) + $keys, JSON_THROW_ON_ERROR),
            ]);
        }
    }

    public function down(): void
    {
        foreach (self::LIMITS as $slug => $keys) {
            $plan = DB::table('core_plans')->where('slug', $slug)->first(['id', 'default_limits']);

            if ($plan === null) {
                continue;
            }

            $current = self::decode($plan->default_limits);

            foreach ($keys as $key => $value) {
                if (array_key_exists($key, $current) && $current[$key] === $value) {
                    unset($current[$key]);
                }
            }

            DB::table('core_plans')->where('id', $plan->id)->update([
                'default_limits' => json_encode($current, JSON_THROW_ON_ERROR),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(mixed $json): array
    {
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? $decoded : [];
    }
};

<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Lifecycle;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Database\DatabaseManager;

final readonly class BillingDataPurger implements TenantDataPurger
{
    public function __construct(private DatabaseManager $database) {}

    public function module(): string
    {
        return 'billing';
    }

    public function purge(int $tenantId): int
    {
        $subscriptions = $this->database->table('billing_subscriptions')->where('tenant_id', $tenantId)->pluck('id')->all();

        $hasInvoices = $this->database->table('billing_invoices')->where('tenant_id', $tenantId)->exists();

        $removed = $this->database->table('billing_checkout_sessions')->where('tenant_id', $tenantId)->delete();
        $removed += $this->database->table('billing_subscription_changes')->where('tenant_id', $tenantId)->delete();
        $removed += $this->database->table('billing_provider_subscriptions')->where('tenant_id', $tenantId)->delete();
        $removed += $this->database->table('billing_notice_logs')->whereIn('subscription_id', $subscriptions)->delete();
        $removed += $this->database->table('billing_coupon_redemptions')->where('tenant_id', $tenantId)->delete();
        $removed += $this->database->table('billing_trial_claims')->where('tenant_id', $tenantId)->delete();
        $removed += $this->database->table('billing_price_locks')->where('tenant_id', $tenantId)->delete();
        $removed += $this->database->table('billing_price_change_notices')->where('tenant_id', $tenantId)->delete();
        $removed += $this->database->table('billing_referrals')->where('referrer_tenant_id', $tenantId)->orWhere('referee_tenant_id', $tenantId)->delete();
        $removed += $this->database->table('billing_referral_links')->where('tenant_id', $tenantId)->delete();

        if ($hasInvoices) {
            return $removed;
        }

        $removed += $this->database->table('billing_subscription_events')->where('tenant_id', $tenantId)->delete();
        $removed += $this->database->table('billing_subscriptions')->where('tenant_id', $tenantId)->delete();

        return $removed;
    }
}

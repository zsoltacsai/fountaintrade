<?php

declare(strict_types=1);

namespace FountainTrade\Billing\PriceChange;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Models\PriceChangeNotice;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Notifications\NoticeSender;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Support\Carbon;

final readonly class PriceChangeNotifier
{
    public function __construct(
        private NoticeSender $notices,
        private ManagesTenantContext $tenants,
        private PlanRepository $plans,
        private PriceChangeAudit $audit,
        private PriceChangeClaim $claim,
    ) {}

    public function notify(PriceChangeNotice $notice): void
    {
        $this->claim->run($notice, PriceChangeNotice::PENDING, function (PriceChangeNotice $claimed): bool {
            $this->deliver($claimed);

            return true;
        });
    }

    private function deliver(PriceChangeNotice $notice): void
    {
        $subscription = Subscription::withoutTenantScope()->where('tenant_id', $notice->tenant_id)->find($notice->subscription_id);

        if (! $subscription instanceof Subscription) {
            return;
        }

        $plan = $this->plans->find($notice->plan_slug);

        $this->notices->sendOnce($notice->tenant_id, $notice->subscription_id, 'price_change:'.$notice->id, 'price_change', [
            'plan' => static fn (string $locale): string => $plan === null ? $notice->plan_slug : ($locale === 'hu' ? $plan->nameHu : $plan->nameEn),
            'old' => static fn (string $locale): string => Money::ofMinor($notice->old_amount_minor, $notice->currency)->format($locale),
            'new' => static fn (string $locale): string => Money::ofMinor($notice->new_amount_minor, $notice->currency)->format($locale),
            'date' => $notice->effective_at->toDateString(),
        ]);

        $this->tenants->runAs($notice->tenant_id, static fn () => $notice->forceFill([
            'status' => PriceChangeNotice::NOTIFIED,
            'notified_at' => Carbon::instance(CarbonImmutable::now()),
        ])->save());

        $this->audit->record('billing.price_change.notified', $subscription, $notice, 'system', null, null);
    }

    public function notifyPending(): int
    {
        $sent = 0;

        PriceChangeNotice::withoutTenantScope()
            ->where('status', PriceChangeNotice::PENDING)
            ->orderBy('id')
            ->each(function (PriceChangeNotice $notice) use (&$sent): void {
                $this->notify($notice);
                $sent++;
            });

        return $sent;
    }
}

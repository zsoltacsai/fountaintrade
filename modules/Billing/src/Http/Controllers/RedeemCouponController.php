<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers;

use FountainTrade\Billing\Contracts\CouponRedemption;
use FountainTrade\Billing\Contracts\CouponRejected;
use FountainTrade\Billing\Http\Requests\RedeemCouponRequest;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final readonly class RedeemCouponController
{
    public function __construct(
        private TenantContext $tenant,
        private CouponRedemption $redemption,
    ) {}

    public function __invoke(RedeemCouponRequest $request): RedirectResponse
    {
        Gate::authorize('billing.subscription.manage');

        try {
            $this->redemption->redeem(
                (int) $this->tenant->currentTenantId(),
                (string) $request->validated('code'),
                (int) $request->user()?->getAuthIdentifier(),
            );
        } catch (CouponRejected) {
            return back()->withErrors(['code' => __('billing::coupons.errors.rejected')]);
        }

        return redirect()->route('billing.overview')->with('status', 'billing-coupon-redeemed');
    }
}

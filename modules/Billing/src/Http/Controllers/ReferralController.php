<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers;

use FountainTrade\Billing\Http\Requests\AttributeReferralRequest;
use FountainTrade\Billing\Models\Referral;
use FountainTrade\Billing\Referrals\ReferralProgram;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class ReferralController
{
    public function __construct(
        private TenantContext $tenant,
        private ReferralProgram $program,
    ) {}

    public function show(): Response
    {
        Gate::authorize('billing.subscription.view');

        $tenantId = (int) $this->tenant->currentTenantId();
        $link = $this->program->linkFor($tenantId);

        return Inertia::render('billing/Referrals', [
            'code' => $link?->code,
            'can_attribute' => Gate::allows('billing.subscription.manage'),
            'counts' => [
                'attributed' => Referral::query()->where('referrer_tenant_id', $tenantId)->where('status', Referral::ATTRIBUTED)->count(),
                'qualified' => Referral::query()->where('referrer_tenant_id', $tenantId)->where('status', Referral::QUALIFIED)->count(),
            ],
        ]);
    }

    public function store(AttributeReferralRequest $request): RedirectResponse
    {
        Gate::authorize('billing.subscription.manage');

        $result = $this->program->attribute(
            (int) $this->tenant->currentTenantId(),
            (string) $request->validated('code'),
            (int) $request->user()?->getAuthIdentifier(),
        );

        if ($result !== 'attributed') {
            return back()->withErrors(['code' => match ($result) {
                'invalid_code' => __('billing::referrals.errors.invalid_code'),
                'already_paying' => __('billing::referrals.errors.already_paying'),
                'already_attributed' => __('billing::referrals.errors.already_attributed'),
                default => __('billing::referrals.errors.unavailable'),
            }]);
        }

        return redirect()->route('billing.referrals.show')->with('status', 'billing-referral-attributed');
    }
}

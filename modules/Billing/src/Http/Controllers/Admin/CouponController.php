<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers\Admin;

use FountainTrade\Billing\Coupons\CouponIssuer;
use FountainTrade\Billing\Coupons\FriendRegistrationSwitch;
use FountainTrade\Billing\Http\Requests\FriendRegistrationRequest;
use FountainTrade\Billing\Http\Requests\IssueCouponRequest;
use FountainTrade\Billing\Http\Requests\ReasonRequest;
use FountainTrade\Billing\Models\Coupon;
use FountainTrade\Billing\Models\CouponCode;
use FountainTrade\Billing\Models\CouponRedemption;
use FountainTrade\Core\Contracts\Entitlements\PlanData;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final readonly class CouponController
{
    public const string NEW_CODES_KEY = 'billing.new_coupon_codes';

    public function __construct(
        private CouponIssuer $issuer,
        private FriendRegistrationSwitch $friendSwitch,
        private PlanRepository $plans,
        private TenantDirectory $directory,
    ) {}

    public function index(): Response
    {
        $coupons = Coupon::query()
            ->withCount([
                'codes as codes_total',
                'codes as codes_redeemed' => static fn ($query) => $query->whereNotNull('redeemed_at'),
                'codes as codes_revoked' => static fn ($query) => $query->whereNotNull('revoked_at'),
            ])
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return Inertia::render('admin/billing/Coupons', [
            'friend_registration_enabled' => $this->friendSwitch->enabled(),
            'plans' => $this->planOptions(),
            'coupons' => $coupons->map(static fn (Coupon $coupon): array => [
                'id' => $coupon->id,
                'name' => $coupon->name,
                'plan' => $coupon->plan_grant_slug,
                'months' => $coupon->plan_grant_months,
                'issued_to' => $coupon->issued_to,
                'expires_at' => $coupon->expires_at?->toIso8601String(),
                'is_active' => $coupon->is_active,
                'codes_total' => (int) $coupon->getAttribute('codes_total'),
                'codes_redeemed' => (int) $coupon->getAttribute('codes_redeemed'),
                'codes_revoked' => (int) $coupon->getAttribute('codes_revoked'),
            ])->all(),
        ]);
    }

    public function show(Coupon $coupon): Response
    {
        $codes = CouponCode::query()->where('coupon_id', $coupon->id)->orderBy('id')->get();
        $redemptions = CouponRedemption::withoutTenantScope()->where('coupon_id', $coupon->id)->get()->keyBy('code_id');

        $newCodes = session()->pull(self::NEW_CODES_KEY);

        return Inertia::render('admin/billing/CouponShow', [
            'coupon' => [
                'id' => $coupon->id,
                'name' => $coupon->name,
                'plan' => $coupon->plan_grant_slug,
                'months' => $coupon->plan_grant_months,
                'issued_to' => $coupon->issued_to,
                'countries' => $coupon->countries,
                'expires_at' => $coupon->expires_at?->toIso8601String(),
                'is_active' => $coupon->is_active,
            ],
            'codes' => $codes->map(function (CouponCode $code) use ($redemptions): array {
                $redemption = $redemptions->get($code->id);

                return [
                    'id' => $code->id,
                    'hint' => $code->code_hint,
                    'status' => $code->revoked_at !== null ? 'revoked' : ($code->redeemed_at !== null ? 'redeemed' : 'available'),
                    'redeemed_at' => $code->redeemed_at?->toIso8601String(),
                    'tenant' => $redemption instanceof CouponRedemption ? $this->directory->find($redemption->tenant_id)?->summary->name : null,
                ];
            })->all(),
            'new_codes' => is_array($newCodes) ? $newCodes : null,
        ]);
    }

    public function store(IssueCouponRequest $request): RedirectResponse
    {
        try {
            $issued = $this->issuer->issue(
                (string) $request->validated('name'),
                (string) $request->validated('plan'),
                $request->months(),
                $request->expiresAt(),
                $this->nullable($request->validated('issued_to')),
                $request->countries(),
                (int) $request->validated('count'),
                (int) $request->user()?->getAuthIdentifier(),
                (string) $request->validated('reason'),
            );
        } catch (PlanNotFound) {
            return back()->withErrors(['plan' => __('billing::billing.admin.errors.unknown_plan')]);
        }

        session()->flash(self::NEW_CODES_KEY, $issued['codes']);

        return redirect()->route('admin.billing.coupons.show', $issued['coupon']->id);
    }

    public function deactivate(ReasonRequest $request, Coupon $coupon): RedirectResponse
    {
        $this->issuer->deactivate($coupon, (int) $request->user()?->getAuthIdentifier(), (string) $request->validated('reason'));

        return back()->with('status', 'billing-coupon-deactivated');
    }

    public function revokeCode(ReasonRequest $request, CouponCode $code): RedirectResponse
    {
        $this->issuer->revokeCode($code, (int) $request->user()?->getAuthIdentifier(), (string) $request->validated('reason'));

        return back()->with('status', 'billing-coupon-code-revoked');
    }

    public function friendRegistration(FriendRegistrationRequest $request): RedirectResponse
    {
        $this->friendSwitch->set(
            $request->boolean('enabled'),
            (int) $request->user()?->getAuthIdentifier(),
            (string) $request->validated('reason'),
        );

        return back()->with('status', 'billing-friend-registration-changed');
    }

    /**
     * @return list<array{slug: string, name: string}>
     */
    private function planOptions(): array
    {
        return array_map(static fn (PlanData $plan): array => ['slug' => $plan->slug, 'name' => $plan->nameHu], $this->plans->all());
    }

    private function nullable(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}

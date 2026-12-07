<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Coupons;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Events\CouponCreated;
use FountainTrade\Billing\Events\CouponRevoked;
use FountainTrade\Billing\Models\Coupon;
use FountainTrade\Billing\Models\CouponCode as CouponCodeModel;
use FountainTrade\Core\Contracts\Entitlements\PlanNotFound;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;

final readonly class CouponIssuer
{
    public function __construct(
        private PlanRepository $plans,
        private DatabaseManager $database,
        private Dispatcher $events,
    ) {}

    /**
     * @param  list<string>|null  $countries
     * @return array{coupon: Coupon, codes: list<string>}
     *
     * @throws PlanNotFound
     */
    public function issue(
        string $name,
        string $planSlug,
        ?int $months,
        ?CarbonImmutable $expiresAt,
        ?string $issuedTo,
        ?array $countries,
        int $count,
        int $actorId,
        string $reason,
    ): array {
        $plan = $this->plans->find($planSlug) ?? throw PlanNotFound::slug($planSlug);

        $issued = $this->database->transaction(function () use ($name, $plan, $months, $expiresAt, $issuedTo, $countries, $count, $actorId): array {
            $coupon = Coupon::query()->create([
                'name' => $name,
                'type' => Coupon::TYPE_PLAN_GRANT,
                'plan_grant_slug' => $plan->slug,
                'plan_grant_months' => $months,
                'countries' => $countries,
                'expires_at' => $expiresAt instanceof CarbonImmutable ? Carbon::instance($expiresAt) : null,
                'issued_to' => $issuedTo,
                'is_active' => true,
                'created_by' => $actorId,
            ]);

            $codes = [];

            for ($index = 0; $index < $count; $index++) {
                $code = CouponCode::generate();

                CouponCodeModel::query()->create([
                    'coupon_id' => $coupon->id,
                    'code_hash' => $code->hash(),
                    'code_hint' => $code->hint(),
                ]);

                $codes[] = $code->display();
            }

            return ['coupon' => $coupon, 'codes' => $codes];
        });

        $this->events->dispatch(new CouponCreated($issued['coupon']->id, $plan->slug, $count, $actorId, $reason, CarbonImmutable::now()));

        return $issued;
    }

    public function revokeCode(CouponCodeModel $code, int $actorId, string $reason): void
    {
        if ($code->revoked_at === null) {
            $code->forceFill(['revoked_at' => now()])->save();

            $this->events->dispatch(new CouponRevoked($code->coupon_id, $code->id, $actorId, $reason, CarbonImmutable::now()));
        }
    }

    public function deactivate(Coupon $coupon, int $actorId, string $reason): void
    {
        if ($coupon->is_active) {
            $coupon->forceFill(['is_active' => false])->save();

            $this->events->dispatch(new CouponRevoked($coupon->id, null, $actorId, $reason, CarbonImmutable::now()));
        }
    }
}

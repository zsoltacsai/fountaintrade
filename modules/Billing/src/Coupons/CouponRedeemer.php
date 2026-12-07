<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Coupons;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\CouponRedemption as CouponRedemptionContract;
use FountainTrade\Billing\Contracts\CouponRejected;
use FountainTrade\Billing\Contracts\SubscriptionData;
use FountainTrade\Billing\Contracts\SubscriptionTenantNotFound;
use FountainTrade\Billing\Events\CouponRedeemed;
use FountainTrade\Billing\Events\CouponRedemptionRejected;
use FountainTrade\Billing\Models\Coupon;
use FountainTrade\Billing\Models\CouponCode as CouponCodeModel;
use FountainTrade\Billing\Models\CouponRedemption as CouponRedemptionModel;
use FountainTrade\Billing\Subscriptions\SubscriptionManager;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

final readonly class CouponRedeemer implements CouponRedemptionContract
{
    public function __construct(
        private FriendRegistrationSwitch $friendSwitch,
        private SubscriptionManager $subscriptions,
        private TenantDirectory $directory,
        private ManagesTenantContext $tenants,
        private DatabaseManager $database,
        private Dispatcher $events,
    ) {}

    public function check(int $tenantId, string $code): bool
    {
        return $this->rejection($tenantId, $code) === null;
    }

    public function redeem(int $tenantId, string $code, int $userId): SubscriptionData
    {
        $detail = $this->directory->find($tenantId) ?? throw SubscriptionTenantNotFound::id($tenantId);
        $failure = $this->rejection($tenantId, $code);

        if ($failure !== null) {
            $this->reject($tenantId, $userId, $failure);
        }

        $parsed = CouponCode::fromInput($code);
        $claimed = $this->claim($tenantId, $parsed, $detail->summary->countryCode);

        if (is_string($claimed)) {
            $this->reject($tenantId, $userId, $claimed);
        }

        [$coupon, $codeModel, $redemption] = $claimed;

        try {
            $data = $this->subscriptions->grantFromCoupon(
                $tenantId,
                (string) $coupon->plan_grant_slug,
                $this->compedUntil($coupon),
                $userId,
                $coupon->id,
            );
        } catch (Throwable) {
            $this->release($tenantId, $codeModel, $redemption);

            $this->reject($tenantId, $userId, 'grant_failed');
        }

        $this->events->dispatch(new CouponRedeemed($tenantId, $coupon->id, $codeModel->id, $data->planSlug, $userId, CarbonImmutable::now()));

        return $data;
    }

    private function rejection(int $tenantId, string $code): ?string
    {
        $parsed = CouponCode::fromInput($code);

        if (! $parsed instanceof CouponCode) {
            return 'malformed';
        }

        $detail = $this->directory->find($tenantId);

        if ($detail === null) {
            return 'tenant';
        }

        $model = CouponCodeModel::query()->with('coupon')->where('code_hash', $parsed->hash())->first();
        $reason = $this->codeProblem($model, $detail->summary->countryCode);

        if ($reason !== null) {
            return $reason;
        }

        $alreadyRedeemed = $this->tenants->runAs($tenantId, static fn (): bool => CouponRedemptionModel::query()
            ->where('coupon_id', $model?->coupon_id)
            ->exists());

        if ($alreadyRedeemed) {
            return 'tenant_already_redeemed';
        }

        return null;
    }

    private function codeProblem(?CouponCodeModel $model, string $countryCode): ?string
    {
        $coupon = $model?->coupon;

        return match (true) {
            ! $model instanceof CouponCodeModel || ! $coupon instanceof Coupon => 'unknown',
            $model->redeemed_at !== null => 'used',
            $model->revoked_at !== null => 'revoked',
            ! $coupon->is_active => 'inactive',
            $coupon->expires_at !== null && $coupon->expires_at->isPast() => 'expired',
            $coupon->countries !== null && $coupon->countries !== [] && ! in_array($countryCode, $coupon->countries, true) => 'country',
            ! $this->friendSwitch->enabled() => 'switch_off',
            default => null,
        };
    }

    /**
     * @return array{0: Coupon, 1: CouponCodeModel, 2: CouponRedemptionModel}|string
     */
    private function claim(int $tenantId, ?CouponCode $parsed, string $countryCode): array|string
    {
        if (! $parsed instanceof CouponCode) {
            return 'malformed';
        }

        return $this->database->transaction(function () use ($tenantId, $parsed, $countryCode): array|string {
            $model = CouponCodeModel::query()->with('coupon')->where('code_hash', $parsed->hash())->lockForUpdate()->first();
            $problem = $this->codeProblem($model, $countryCode);

            if ($problem !== null || ! $model instanceof CouponCodeModel || ! $model->coupon instanceof Coupon) {
                return $problem ?? 'unknown';
            }

            $redemption = $this->tenants->runAs($tenantId, function () use ($model): ?CouponRedemptionModel {
                if (CouponRedemptionModel::query()->where('coupon_id', $model->coupon_id)->exists()) {
                    return null;
                }

                try {
                    return $this->database->transaction(static fn (): CouponRedemptionModel => CouponRedemptionModel::query()->create([
                        'coupon_id' => $model->coupon_id,
                        'code_id' => $model->id,
                        'redeemed_at' => now(),
                    ]));
                } catch (UniqueConstraintViolationException) {
                    return null;
                }
            });

            if (! $redemption instanceof CouponRedemptionModel) {
                return 'tenant_already_redeemed';
            }

            $model->forceFill(['redeemed_at' => now()])->save();

            return [$model->coupon, $model, $redemption];
        });
    }

    private function release(int $tenantId, CouponCodeModel $code, CouponRedemptionModel $redemption): void
    {
        $this->database->transaction(function () use ($tenantId, $code, $redemption): void {
            $this->tenants->runAs($tenantId, static fn () => $redemption->delete());
            $code->forceFill(['redeemed_at' => null])->save();
        });
    }

    private function compedUntil(Coupon $coupon): ?CarbonImmutable
    {
        return $coupon->plan_grant_months === null ? null : CarbonImmutable::now()->addMonthsNoOverflow($coupon->plan_grant_months);
    }

    private function reject(int $tenantId, int $userId, string $failure): never
    {
        $this->events->dispatch(new CouponRedemptionRejected($tenantId, $userId, $failure, CarbonImmutable::now()));

        throw CouponRejected::uniform();
    }
}

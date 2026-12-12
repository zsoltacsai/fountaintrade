<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use FountainTrade\Billing\Models\Referral;
use FountainTrade\Billing\Referrals\ReferralProgram;
use Illuminate\Console\Command;

final class ReviewReferrals extends Command
{
    public const string NAME = 'ft:billing:referrals:review';

    protected $signature = self::NAME.' {--requalify : Check the referrals waiting for review again, for example after a tax number was added; referrals past the 90 day review window expire}';

    protected $description = 'List the qualified referrals with pending rewards and the referrals waiting for review.';

    public function handle(ReferralProgram $program): int
    {
        if (! $program->enabled()) {
            $this->components->warn('The billing.referrals flag is off; nothing was changed.');

            return self::SUCCESS;
        }

        if ($this->option('requalify')) {
            Referral::query()->where('status', Referral::REVIEW)->orderBy('id')->each(
                static fn (Referral $referral): ?Referral => $program->qualify($referral->referee_tenant_id, true),
            );
        }

        $rows = Referral::query()
            ->whereIn('status', [Referral::REVIEW, Referral::QUALIFIED])
            ->where(static function ($query): void {
                $query->where('status', Referral::REVIEW)->orWhere('referrer_reward', Referral::REWARD_PENDING)->orWhere('referee_reward', Referral::REWARD_PENDING);
            })
            ->orderBy('id')
            ->get()
            ->map(static fn (Referral $referral): array => [
                $referral->id,
                $referral->referrer_tenant_id,
                $referral->referee_tenant_id,
                $referral->status,
                $referral->reject_reason ?? '',
                $referral->qualified_at?->toDateString() ?? '',
                $referral->referrer_reward.'/'.$referral->referee_reward,
                $referral->status === Referral::REVIEW ? ($program->reviewDeadline($referral)?->toDateString() ?? '') : '',
            ])
            ->all();

        $this->table(['id', 'referrer', 'referee', 'status', 'reason', 'qualified', 'rewards', 'review until'], $rows);

        return self::SUCCESS;
    }
}

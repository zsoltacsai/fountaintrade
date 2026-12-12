<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use FountainTrade\Billing\Referrals\ReferralProgram;
use Illuminate\Console\Command;

final class CreditReferralReward extends Command
{
    public const string NAME = 'ft:billing:referrals:credit';

    protected $signature = self::NAME.' {referral : The referral id} {--party= : referrer or referee} {--note= : Where and how the credit was applied}';

    protected $description = 'Mark the pending referral reward of one party as credited after the credit was applied by hand.';

    public function handle(ReferralProgram $program): int
    {
        $party = (string) $this->option('party');
        $note = trim((string) $this->option('note'));

        if (! in_array($party, ['referrer', 'referee'], true) || $note === '') {
            $this->components->error('A --party (referrer or referee) and a --note are required.');

            return self::INVALID;
        }

        if (! $program->enabled()) {
            $this->components->warn('The billing.referrals flag is off; nothing was changed.');

            return self::SUCCESS;
        }

        if (! $program->creditReward((int) $this->argument('referral'), $party, null, $note)) {
            $this->components->error('The referral is not qualified or the reward of this party is not pending.');

            return self::FAILURE;
        }

        $this->components->info('The reward was marked as credited.');

        return self::SUCCESS;
    }
}

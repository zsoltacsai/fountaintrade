<?php

declare(strict_types=1);

return [
    'title' => 'Refer a workspace',
    'description' => 'Share your code with another business. When their first payment is confirmed, the referral is checked and recorded.',
    'link' => 'Referrals',
    'back' => 'Back to the subscription',
    'your_code' => 'Your referral code',
    'attributed' => 'Waiting for a first payment',
    'qualified' => 'Qualified',
    'reward_note' => 'Both workspaces get one month of the plan fee as invoice credit after the referred workspace\'s first live payment, up to 12 months of credit per referrer. The credit is applied by hand, not automatically; a referral with a missing tax number stays in review for 90 days.',
    'code_unavailable' => 'A referral code is available once your workspace has a paid subscription.',
    'enter' => [
        'title' => 'Were you referred?',
        'description' => 'Enter the code you received before your first payment. It cannot be changed afterwards.',
        'label' => 'Referral code',
        'submit' => 'Use code',
    ],
    'errors' => [
        'unavailable' => 'Referrals are not available right now.',
        'invalid_code' => 'This referral code is not valid.',
        'already_paying' => 'A code can only be used before the first payment.',
        'already_attributed' => 'A referral code has already been used for this workspace.',
    ],
];

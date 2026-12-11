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
    'reward_note' => 'Rewards are not applied automatically. Qualified referrals are recorded and the reward is arranged with you separately.',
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

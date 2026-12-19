<?php

declare(strict_types=1);

return [
    'manage' => [
        'title' => 'Manage your subscription',
        'change_plan' => 'Change plan',
        'portal' => 'Payment method and invoices',
    ],
    'upgrade' => [
        'notice' => 'Upgrades take effect immediately, and the payment provider charges the prorated difference for the rest of the current period right away. Switching to a lower plan is not available yet.',
        'submit' => 'Switch to this plan',
    ],
    'price_change' => [
        'title' => 'Price change from :date',
        'description' => 'The price of your plan changes from :old to :new from :date, starting with the billing period that begins then. Until then nothing changes. You can cancel free of charge at any time before that date.',
    ],
    'cancellation' => [
        'start' => 'Cancel subscription',
        'confirm' => 'Your subscription stays active until the end of the paid period, then your workspace becomes read-only. Nothing is refunded automatically. You can withdraw the cancellation until then.',
        'confirm_submit' => 'Yes, cancel at the end of the period',
        'keep' => 'Keep my subscription',
        'scheduled_title' => 'Cancellation scheduled',
        'scheduled_description' => 'Your subscription ends on :date. Until then everything keeps working.',
        'scheduled_no_date' => 'Your subscription ends at the end of the current period. Until then everything keeps working.',
        'withdraw' => 'Withdraw the cancellation',
    ],
    'errors' => [
        'unavailable' => 'This change is not available at the moment.',
        'price_unavailable' => 'No price can be calculated for this selection.',
        'downgrade_unavailable' => 'Switching to a lower plan or a shorter billing cycle is not available yet. Contact support if you need it.',
        'no_change' => 'You are already on this plan and billing cycle.',
        'payment_due' => 'There is an overdue payment. Settle it before changing your plan.',
        'not_cancelable' => 'This subscription cannot be cancelled here.',
        'nothing_scheduled' => 'There is no scheduled cancellation.',
        'provider_error' => 'The payment provider could not process the request. Please try again later.',
        'payment_action_required' => 'The plan change was not applied because your card could not be charged without extra confirmation (for example 3-D Secure) or was declined. Update or replace your card under "Payment method and invoices", or contact support, then try again.',
        'cancellation_pending' => 'A cancellation is scheduled for the end of the period. Withdraw it before changing your plan.',
    ],
];

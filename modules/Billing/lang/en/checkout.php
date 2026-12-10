<?php

declare(strict_types=1);

return [
    'subscribe' => 'Subscribe',
    'starting' => 'Redirecting to the payment page…',
    'notice' => 'You are redirected to the payment page. Your access changes only after the payment is confirmed.',
    'return_title' => 'Payment received for processing',
    'return_description' => 'The payment is being confirmed. Your subscription updates automatically; refresh this page in a moment. Nothing changes until the confirmation arrives.',
    'errors' => [
        'unavailable' => 'Payment is not available at the moment. Please try again later.',
        'country_not_supported' => 'Online payment is not available for your country yet.',
        'already_subscribed' => 'Your workspace already has a paid subscription. Plan changes are not available yet.',
        'addons_unavailable' => 'Add-ons cannot be purchased online yet.',
        'price_unavailable' => 'No price can be calculated for this selection.',
        'in_progress' => 'A payment is already being started for this workspace. Please try again in a moment.',
        'provider_error' => 'The payment page could not be opened. Please try again later.',
    ],
];

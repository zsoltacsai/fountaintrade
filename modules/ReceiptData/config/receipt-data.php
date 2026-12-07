<?php

declare(strict_types=1);

return [
    'sandbox_base_url' => 'https://bv-receipt-if.enyugta.nav.gov.hu/v1',
    'production_base_url' => 'https://receipt-if.enyugta.nav.gov.hu/v1',
    'production_enabled' => false,
    'pos_cash_rounding_ready' => false,
    'issuing_software_name' => 'Vendolum',
    'deadline' => [
        'calendar_days' => 3,
        'warn_when_days_left' => 1,
        'lookback_days' => 14,
    ],
];

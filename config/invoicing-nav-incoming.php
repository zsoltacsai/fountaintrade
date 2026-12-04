<?php

declare(strict_types=1);

return [
    'sandbox_url' => env('NAV_INCOMING_SANDBOX_URL', 'https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3/tokenExchange'),
    'software' => [
        'id' => env('NAV_SOFTWARE_ID', 'FOUNTAINTRADE-2000'),
        'name' => env('NAV_SOFTWARE_NAME', 'FountainTrade'),
        'operation' => env('NAV_SOFTWARE_OPERATION', 'ONLINE_SERVICE'),
        'main_version' => env('NAV_SOFTWARE_MAIN_VERSION', '2.0'),
        'dev_name' => env('NAV_SOFTWARE_DEV_NAME', 'FountainTrade'),
        'dev_contact' => env('NAV_SOFTWARE_DEV_CONTACT', 'support@fountaintrade.hu'),
    ],
];

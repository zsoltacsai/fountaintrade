<?php

declare(strict_types=1);

return [
    'production_enabled' => (bool) env('RECEIPT_DATA_PRODUCTION_ENABLED', false),
    'pos_cash_rounding_ready' => (bool) env('RECEIPT_DATA_POS_CASH_ROUNDING_READY', false),
];

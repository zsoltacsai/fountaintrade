<?php

declare(strict_types=1);

return [
    'inbound_retention_days' => (int) env('CHANNELS_INBOUND_RETENTION_DAYS', 30),
    'inbound_requeue_after_seconds' => 120,
];

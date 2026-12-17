<?php

declare(strict_types=1);

return [
    'inbound_retention_days' => 30,
    'inbound_requeue_after_seconds' => 120,
    'orders_per_hour' => 2000,
    'orders_initial_days' => 1,
    'sync_run_retention_days' => 90,
    'alert_interval_minutes' => 60,
    'degraded_alert_after_hours' => 24,
    'reconcile_interval_hours' => 24,
];

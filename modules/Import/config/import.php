<?php

declare(strict_types=1);

return [
    'disk' => 's3',
    'max_file_bytes' => 20 * 1024 * 1024,
    'max_rows' => 100000,
    'max_columns' => 200,
    'max_cell_length' => 32767,
    'chunk_size' => 200,
    'preview_rows' => 20,
    'upload_retention_hours' => 24,
    'file_retention_days' => 7,
    'ledger_retention_days' => 90,
    'stalled_after_minutes' => 15,
    'problems_per_page' => 50,
    'require_clean_blocking_warnings' => ['quantity_separator_ambiguous'],
];

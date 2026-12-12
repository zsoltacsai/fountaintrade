<?php

declare(strict_types=1);

return [
    'disk' => config('filesystems.app_files', 's3'),
    'max_file_bytes' => 20 * 1024 * 1024,
    'max_rows' => 100000,
    'max_columns' => 200,
    'max_cells' => 5000000,
    'max_cell_length' => 32767,
    'chunk_size' => 200,
    'preview_rows' => 20,
    'upload_retention_hours' => 24,
    'file_retention_days' => 7,
    'ledger_retention_days' => 90,
    'undo_window_days' => 14,
    'max_templates' => 50,
    'stalled_after_minutes' => 15,
    'problems_per_page' => 50,
    'require_clean_blocking_warnings' => ['quantity_separator_ambiguous'],
    'migration' => [
        'order' => ['suppliers', 'products', 'stock', 'customers'],
        'requires' => ['stock' => ['products']],
    ],
    'archive' => [
        'max_entries' => 200,
        'max_entry_bytes' => 64 * 1024 * 1024,
        'max_total_bytes' => 200 * 1024 * 1024,
        'max_ratio' => 100,
    ],
    'spreadsheet' => [
        'window_cells' => 100000,
        'max_seconds' => 300,
        'max_memory_bytes' => 192 * 1024 * 1024,
    ],
];

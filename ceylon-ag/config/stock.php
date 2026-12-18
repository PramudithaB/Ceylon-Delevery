<?php

/*
| Bulk item registration: upload → unique IDs → mandatory label print → In Warehouse.
| One uploaded record = one item. There are no stock quantities, levels or values.
*/

return [
    // Upload size is also capped by PHP's upload_max_filesize (currently 2 MB on this machine).
    'max_upload_kb' => (int) env('STOCK_MAX_UPLOAD_KB', 10240),

    // Records (items) per upload.
    'max_rows' => (int) env('STOCK_MAX_ROWS', 20000),

    // Uploads with more items than this are saved on the queue.
    'sync_unit_limit' => (int) env('STOCK_SYNC_UNIT_LIMIT', 2000),

    // Labels per print job. Every upload saved straight away fits in one job,
    // so all its labels print together.
    'max_labels_per_job' => (int) env('STOCK_MAX_LABELS_PER_JOB', 2000),

    // Orders per Bulk Order Entry save. The browser sends them in parts of order_part_rows;
    // the server saves them all in one transaction (never on the queue), and labels print
    // in sheets of max_labels_per_job, the next sheet opening as each one is confirmed.
    'max_order_rows' => (int) env('STOCK_MAX_ORDER_ROWS', 20000),
    'order_part_rows' => 1000,

    // Thermal labels: 4 × 6 inch, one label per page.
    'label_sizes' => [
        '4x6' => ['4 × 6 inch thermal', '4in', '6in'],
    ],
    'default_label_size' => '4x6',

    // Confirming a print puts the items In Warehouse.
    'receive_on_print_confirm' => true,

    // External API
    'api_rate_per_minute' => (int) env('STOCK_API_RATE_PER_MINUTE', 60),
    'api_max_items' => (int) env('STOCK_API_MAX_ITEMS', 1000),
    'api_max_body_kb' => (int) env('STOCK_API_MAX_BODY_KB', 1024),
];

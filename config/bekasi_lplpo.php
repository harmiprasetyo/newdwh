<?php
return [
 'enabled' => env('BEKASI_LPLPO_SYNC_ENABLED', false),
 'mode' => env('BEKASI_LPLPO_SYNC_MODE','development'),
 'start_date' => env('BEKASI_LPLPO_START_DATE'),
 'lookback_days' => (int) env('BEKASI_LPLPO_LOOKBACK_DAYS', 35),
 'limit' => (int) env('BEKASI_LPLPO_LIMIT',100),
 'pages_per_run' => (int) env('BEKASI_LPLPO_PAGES_PER_RUN',5),
 'max_pages' => (int) env('BEKASI_LPLPO_MAX_PAGES',10000),
];

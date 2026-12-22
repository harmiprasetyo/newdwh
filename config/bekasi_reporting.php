<?php

return [
    // Attributes from users_app (confirmed DDL). master_faskes uses kodeKabupaten.
    // Empty or unrecognized values must deny access, never expand it.
    'user_fields' => [
        'faskes' => env('BEKASI_REPORT_USER_FASKES_FIELD', 'kodeFaskes'),
        'province' => env('BEKASI_REPORT_USER_PROVINCE_FIELD', 'kodePropinsi'),
        'city' => env('BEKASI_REPORT_USER_CITY_FIELD', 'kodeKota'),
    ],
];

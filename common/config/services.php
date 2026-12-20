<?php

declare(strict_types=1);

return [
    'onlyfans' => [
        'base_url' => env('ONLYFANS_BASE_URL', 'https://onlyfans.com'),
        'fake_base_url' => env('ONLYFANS_FAKE_BASE_URL', 'http://app:8000'),
        'timeout' => (int) env('ONLYFANS_TIMEOUT', 10),
        'sync_limit' => (int) env('ONLYFANS_SYNC_LIMIT', 5000),
        'app_token' => env('ONLYFANS_APP_TOKEN', '33d57ade8c02dbc5a333db99ff9ae26a'),
        'static_param' => env('ONLYFANS_STATIC_PARAM', 'kU4SqJsbqYEMcRvbGeO3ekIGHIN7lmkJ'),
        'sign_start' => env('ONLYFANS_SIGN_START', '69844'),
        'sign_end' => env('ONLYFANS_SIGN_END', '6b253f2b'),
        'checksum_indexes' => array_map('intval', explode(',', env('ONLYFANS_CHECKSUM_INDEXES', '8,6,11,30,14,19,14,32,14,37,0,39,11,17,39,24,25,6,31,6,32,2,17,8,23,12,15,3,38,2,2,32'))),
        'checksum_constant' => (int) env('ONLYFANS_CHECKSUM_CONSTANT', -1323),
    ],
];

<?php

return [
    'max_file_kilobytes' => (int) env('IMPORT_MAX_FILE_KB', 20480),
    'max_bill_file_kilobytes' => (int) env('IMPORT_MAX_BILL_FILE_KB', 102400),
    'max_individual_file_kilobytes' => (int) env('IMPORT_MAX_INDIVIDUAL_FILE_KB', 102400),
    'max_rows' => (int) env('IMPORT_MAX_ROWS', 250000),
    'admission_prefixes' => [
        'chromepet' => [
            'ip' => env('IMPORT_CHROMEPET_IP_PREFIX', 'PH/IP/'),
            'er' => env('IMPORT_CHROMEPET_ER_PREFIX', 'PH/ER/'),
        ],
        'oragadam' => [
            'ip' => env('IMPORT_ORAGADAM_IP_PREFIX', 'PH/IP/ORG/'),
            'er' => env('IMPORT_ORAGADAM_ER_PREFIX', 'PH/ER/ORG/'),
        ],
    ],
];

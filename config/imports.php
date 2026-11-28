<?php

return [
    'process_inline' => env('IMPORT_PROCESS_INLINE', false),
    'max_file_kilobytes' => (int) env('IMPORT_MAX_FILE_KB', 20480),
    'max_rows' => (int) env('IMPORT_MAX_ROWS', 250000),
];

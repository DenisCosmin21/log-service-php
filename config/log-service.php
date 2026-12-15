<?php

return [
    'SOURCE' => env('SOURCE', ''),
    'API_KEY' => env('API_KEY', ''),
    'API_PASSWORD' => env('API_PASSWORD', ''),
    'LOG_API_URL' => env('LOG_API_URL', 'https://logs.mezoni.ro/api/logs'),
    'LOG_ALL_PATH' => env('LOG_ALL_PATH', 'log_records/all.log'),
];

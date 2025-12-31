<?php

define('API_KEYS', [
    'BaT1804_PeiK_SecReT_KeY_9K7mN2pQ4rT8vX1zA',  
]);


define('ALLOWED_ORIGINS', [
    // Local / test
    'http://peik-1804.test',
    'http://localhost:8000',      // Laravel serve
    'http://localhost',           // Apache
    'http://127.0.0.1:8000',      // Laravel serve
    'http://127.0.0.1',           // Apache

    // Production domains for Peik
    'https://peik-1804.ir',
    'https://www.peik-1804.ir',
]);

// Rate Limiting Settings
define('RATE_LIMIT_ENABLED', false);  
define('RATE_LIMIT_MAX_REQUESTS', 100);  
define('RATE_LIMIT_TIME_WINDOW', 3600);

// Logging Settings
define('API_LOG_ENABLED', true);
define('API_LOG_PATH', __DIR__ . '/logs/api_requests.log');


return [
    'api_keys' => API_KEYS,
    'allowed_origins' => ALLOWED_ORIGINS,
    'rate_limit' => [
        'enabled' => RATE_LIMIT_ENABLED,
        'max_requests' => RATE_LIMIT_MAX_REQUESTS,
        'time_window' => RATE_LIMIT_TIME_WINDOW,
    ],
    'logging' => [
        'enabled' => API_LOG_ENABLED,
        'path' => API_LOG_PATH,
    ],
];



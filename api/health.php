<?php
/**
 * Health Check Endpoint
 * این endpoint برای بررسی سلامت API و دیتابیس استفاده می‌شود
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$health = [
    'status' => 'healthy',
    'timestamp' => date('Y-m-d H:i:s'),
    'checks' => []
];

// Check 1: PHP Version
$health['checks']['php'] = [
    'status' => 'ok',
    'version' => PHP_VERSION,
    'required' => '7.4.0',
    'met' => version_compare(PHP_VERSION, '7.4.0', '>=')
];

// Check 2: Required Extensions
$requiredExtensions = ['pdo', 'pdo_mysql', 'json', 'mbstring'];
$extensionsStatus = [];
foreach ($requiredExtensions as $ext) {
    $extensionsStatus[$ext] = extension_loaded($ext);
}
$health['checks']['extensions'] = [
    'status' => in_array(false, $extensionsStatus) ? 'warning' : 'ok',
    'required' => $requiredExtensions,
    'loaded' => $extensionsStatus
];

// Check 3: Config File
try {
    require_once dirname(__DIR__) . '/config.php';
    $health['checks']['config'] = [
        'status' => 'ok',
        'message' => 'Config file loaded successfully'
    ];
} catch (Exception $e) {
    $health['checks']['config'] = [
        'status' => 'error',
        'message' => 'Config file error: ' . $e->getMessage()
    ];
    $health['status'] = 'unhealthy';
}

// Check 4: Database Connection
try {
    require_once dirname(__DIR__) . '/config.php';
    $db = Database::getInstance();
    
    // Test query
    $db->query("SELECT 1 as test");
    $result = $db->getOne();
    
    if ($result && $result['test'] == 1) {
        // Get customer count
        $db->query("SELECT COUNT(*) as count FROM customers");
        $countResult = $db->getOne();
        
        $health['checks']['database'] = [
            'status' => 'ok',
            'message' => 'Database connection successful',
            'customer_count' => $countResult['count'] ?? 0
        ];
    } else {
        $health['checks']['database'] = [
            'status' => 'error',
            'message' => 'Database query failed'
        ];
        $health['status'] = 'unhealthy';
    }
} catch (Exception $e) {
    $health['checks']['database'] = [
        'status' => 'error',
        'message' => 'Database error: ' . $e->getMessage()
    ];
    $health['status'] = 'unhealthy';
}

// Check 5: Logs Directory
$logsDir = dirname(__DIR__) . '/logs';
if (!is_dir($logsDir)) {
    $health['checks']['logs'] = [
        'status' => 'warning',
        'message' => 'Logs directory does not exist',
        'writable' => false
    ];
} else {
    $health['checks']['logs'] = [
        'status' => is_writable($logsDir) ? 'ok' : 'warning',
        'message' => is_writable($logsDir) ? 'Logs directory is writable' : 'Logs directory is not writable',
        'writable' => is_writable($logsDir),
        'path' => $logsDir
    ];
}

// Check 6: API Config
try {
    $apiConfig = require dirname(__DIR__) . '/config_api.php';
    $health['checks']['api_config'] = [
        'status' => 'ok',
        'message' => 'API configuration loaded',
        'api_keys_count' => count($apiConfig['api_keys']),
        'logging_enabled' => $apiConfig['logging']['enabled'],
        'rate_limit_enabled' => $apiConfig['rate_limit']['enabled']
    ];
} catch (Exception $e) {
    $health['checks']['api_config'] = [
        'status' => 'error',
        'message' => 'API config error: ' . $e->getMessage()
    ];
}

// Overall status based on checks
$hasError = false;
foreach ($health['checks'] as $check) {
    if ($check['status'] === 'error') {
        $hasError = true;
        break;
    }
}

if ($hasError) {
    $health['status'] = 'unhealthy';
    http_response_code(503);
} else {
    http_response_code(200);
}

echo json_encode($health, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);


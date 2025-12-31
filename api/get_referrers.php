<?php
/**
 * Battery 1804 - Get Referrers and Managers API
 * 
 * Ø§ÛŒÙ† API Ù„ÛŒØ³Øª Ù…Ø¹Ø±Ùâ€ŒÙ‡Ø§ Ùˆ Ù…Ù†ÛŒØ¬Ø±Ù‡Ø§ Ø±Ø§ Ø¨Ø±Ø§ÛŒ Ø³ÛŒØ³ØªÙ… Ù¾ÛŒÚ© ÙØ±Ø§Ù‡Ù… Ù…ÛŒâ€ŒÚ©Ù†Ø¯
 * 
 * Endpoint: GET /api/get_referrers.php
 * 
 * Parameters:
 *   - q: Query string for search (optional)
 *   - api_key: Ú©Ù„ÛŒØ¯ API Ø¨Ø±Ø§ÛŒ Ø§Ø­Ø±Ø§Ø² Ù‡ÙˆÛŒØª (required)
 * 
 * Response: JSON
 */

header('Content-Type: application/json; charset=utf-8');
// Allow multiple origins (CORS for cross-origin requests)
$allowedOrigins = [
    'http://peik-1804.test', 
    'https://www.peik-1804.ir',
    'http://localhost:8000', 
    'http://localhost', 
    'https://localhost',
    'http://127.0.0.1:8000',
    'http://127.0.0.1'
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';

// Ø¯Ø± Ù…Ø­ÛŒØ· Production ÙÙ‚Ø· originâ€ŒÙ‡Ø§ÛŒ Ù…Ø¬Ø§Ø² Ø±Ø§ Ù‚Ø¨ÙˆÙ„ Ú©Ù†
if (in_array($origin, $allowedOrigins)) {
    header('Access-Control-Allow-Origin: ' . $origin);
} else {
    // Ø¯Ø± Ù…Ø­ÛŒØ· Development Ø§Ø¬Ø§Ø²Ù‡ Ù‡Ù…Ù‡ originâ€ŒÙ‡Ø§ (Ø¨Ø±Ø§ÛŒ ØªØ³Øª)
    $isProduction = (isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] === 'battery-1804.ir' && isset($_SERVER['HTTPS']));
    if (!$isProduction) {
        header('Access-Control-Allow-Origin: *');
    }
}

header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once dirname(__DIR__) . '/config.php';

// Load API configuration
$apiConfig = require_once dirname(__DIR__) . '/config_api.php';

/**
 * Ø¨Ø±Ø±Ø³ÛŒ API Key
 */
function validateApiKey($apiKey) {
    global $apiConfig;
    return in_array($apiKey, $apiConfig['api_keys']);
}

/**
 * Ø¨Ø±Ø±Ø³ÛŒ Origin
 */
function validateOrigin() {
    global $apiConfig;
    $origin = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    
    // Ø§Ú¯Ø± origin Ø®Ø§Ù„ÛŒ Ø§Ø³ØªØŒ Ø§Ø¬Ø§Ø²Ù‡ Ø¨Ø¯Ù‡ (Ø¨Ø±Ø§ÛŒ Ø¯Ø±Ø®ÙˆØ§Ø³Øªâ€ŒÙ‡Ø§ÛŒ Ù…Ø³ØªÙ‚ÛŒÙ…)
    if (empty($origin)) {
        return true;
    }
    
    foreach ($apiConfig['allowed_origins'] as $allowedOrigin) {
        if (strpos($origin, $allowedOrigin) !== false) {
            return true;
        }
    }
    
    return false;
}

// Ø¨Ø±Ø±Ø³ÛŒ Origin
if (!validateOrigin()) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Forbidden: Origin not allowed'
    ]);
    exit;
}

// Ø¨Ø±Ø±Ø³ÛŒ API Key
$apiKey = $_GET['api_key'] ?? $_SERVER['HTTP_X_API_KEY'] ?? '';

if (empty($apiKey) || !validateApiKey($apiKey)) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized: Invalid or missing API key'
    ]);
    exit;
}

try {
    $db = Database::getInstance();
    
    // Ø¯Ø±ÛŒØ§ÙØª query string Ø¨Ø±Ø§ÛŒ Ø¬Ø³ØªØ¬Ùˆ (Ø§Ø®ØªÛŒØ§Ø±ÛŒ)
    $q = isset($_GET['q']) ? trim($_GET['q']) : '';
    
    // Ù†Ø±Ù…Ø§Ù„â€ŒØ³Ø§Ø²ÛŒ Ø§Ø¹Ø¯Ø§Ø¯ ÙØ§Ø±Ø³ÛŒ/Ø¹Ø±Ø¨ÛŒ
    $faDigits = ['Û°','Û±','Û²','Û³','Û´','Ûµ','Û¶','Û·','Û¸','Û¹','Ù ','Ù¡','Ù¢','Ù£','Ù¤','Ù¥','Ù¦','Ù§','Ù¨','Ù©'];
    $enDigits = ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'];
    $q_norm = str_replace($faDigits, $enDigits, $q);
    $like1 = '%' . $q . '%';
    $like2 = '%' . $q_norm . '%';
    
    $results = [];
    
    // Ø¬Ø³ØªØ¬ÙˆÛŒ Ù…Ø¹Ø±Ùâ€ŒÙ‡Ø§
    // Allow search even with empty query to show all referrers, or with at least 2 characters
    if (empty($q) || mb_strlen($q) >= 2) {
        $sql = "SELECT 
                    r.id, r.name, r.phone, r.referral_code,
                    COALESCE(u.name, 'Ø§Ø¯Ù…ÛŒÙ†') AS manager_name,
                    'referrer' AS type
                 FROM referrers r
                 LEFT JOIN users u ON u.id = r.manager_id";
        
        $params = [];
        
        if (!empty($q)) {
            // Ø¬Ø³ØªØ¬Ùˆ Ø¯Ø± Ù†Ø§Ù…ØŒ Ø´Ù…Ø§Ø±Ù‡ ØªÙ„ÙÙ† Ùˆ Ú©Ø¯ Ù…Ø¹Ø±Ù
            // Ø§Ø³ØªÙØ§Ø¯Ù‡ Ø§Ø² Ù‡Ø± Ø¯Ùˆ ÙØ±Ù…Øª (ÙØ§Ø±Ø³ÛŒ Ùˆ Ø§Ù†Ú¯Ù„ÛŒØ³ÛŒ) Ø¨Ø±Ø§ÛŒ Ø§Ø·Ù…ÛŒÙ†Ø§Ù† Ø§Ø² Ø¬Ø³ØªØ¬ÙˆÛŒ ØµØ­ÛŒØ­
            $sql .= " WHERE (r.name LIKE :q1 OR r.name LIKE :q2)
                     OR (r.phone LIKE :q3 OR r.phone LIKE :q4)
                     OR (r.referral_code LIKE :q5 OR r.referral_code LIKE :q6)";
            $params = [
                'q1' => $like1,  // Ù†Ø§Ù… Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ ÙØ§Ø±Ø³ÛŒ/Ø¹Ø±Ø¨ÛŒ
                'q2' => $like2,  // Ù†Ø§Ù… Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ Ø§Ù†Ú¯Ù„ÛŒØ³ÛŒ
                'q3' => $like1,  // Ø´Ù…Ø§Ø±Ù‡ ØªÙ„ÙÙ† Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ ÙØ§Ø±Ø³ÛŒ/Ø¹Ø±Ø¨ÛŒ
                'q4' => $like2,  // Ø´Ù…Ø§Ø±Ù‡ ØªÙ„ÙÙ† Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ Ø§Ù†Ú¯Ù„ÛŒØ³ÛŒ
                'q5' => $like1,  // Ú©Ø¯ Ù…Ø¹Ø±Ù Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ ÙØ§Ø±Ø³ÛŒ/Ø¹Ø±Ø¨ÛŒ
                'q6' => $like2   // Ú©Ø¯ Ù…Ø¹Ø±Ù Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ Ø§Ù†Ú¯Ù„ÛŒØ³ÛŒ
            ];
        }
        
        $sql .= " ORDER BY r.name ASC LIMIT 50";
        
        $db->query($sql, $params);
        $referrers = $db->getAll() ?: [];
        
        foreach ($referrers as $r) {
            $name = (string)($r['name'] ?? '');
            $phone = (string)($r['phone'] ?? '');
            $referralCode = (string)($r['referral_code'] ?? '');
            
            // Ø³Ø§Ø®Øª Ù…ØªÙ† Ù†Ù…Ø§ÛŒØ´ÛŒ Ø´Ø§Ù…Ù„ Ù†Ø§Ù…ØŒ Ø´Ù…Ø§Ø±Ù‡ ØªÙ„ÙÙ† Ùˆ Ú©Ø¯ Ù…Ø¹Ø±Ù
            $displayParts = [];
            if ($name) $displayParts[] = $name;
            if ($phone) $displayParts[] = $phone;
            if ($referralCode) $displayParts[] = 'Ú©Ø¯: ' . $referralCode;
            
            $displayText = implode(' - ', $displayParts);
            
            $results[] = [
                'id' => (int)$r['id'],
                'name' => $name,
                'phone' => $phone,
                'referral_code' => $referralCode,
                'manager_name' => (string)($r['manager_name'] ?? 'Ø§Ø¯Ù…ÛŒÙ†'),
                'type' => 'referrer',
                'is_direct_sale' => false,
                'display_text' => $displayText
            ];
        }
    }
    
    // Ø¬Ø³ØªØ¬ÙˆÛŒ Ù…Ù†ÛŒØ¬Ø±Ù‡Ø§ (Ø¨Ø±Ø§ÛŒ ÙØ±ÙˆØ´ Ù…Ø³ØªÙ‚ÛŒÙ…)
    if (empty($q) || mb_strlen($q) >= 2) {
        $sql = "SELECT 
                    id, name, phone, referral_code,
                    'manager' AS type
                 FROM users
                 WHERE role = 'manager'";
        
        $params = [];
        
        if (!empty($q)) {
            // Ø¬Ø³ØªØ¬Ùˆ Ø¯Ø± Ù†Ø§Ù…ØŒ Ø´Ù…Ø§Ø±Ù‡ ØªÙ„ÙÙ† Ùˆ Ú©Ø¯ Ù…Ø¹Ø±Ù
            // Ø§Ø³ØªÙØ§Ø¯Ù‡ Ø§Ø² Ù‡Ø± Ø¯Ùˆ ÙØ±Ù…Øª (ÙØ§Ø±Ø³ÛŒ Ùˆ Ø§Ù†Ú¯Ù„ÛŒØ³ÛŒ) Ø¨Ø±Ø§ÛŒ Ø§Ø·Ù…ÛŒÙ†Ø§Ù† Ø§Ø² Ø¬Ø³ØªØ¬ÙˆÛŒ ØµØ­ÛŒØ­
            $sql .= " AND ((name LIKE :q1 OR name LIKE :q2)
                     OR (phone LIKE :q3 OR phone LIKE :q4)
                     OR (referral_code LIKE :q5 OR referral_code LIKE :q6))";
            $params = [
                'q1' => $like1,  // Ù†Ø§Ù… Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ ÙØ§Ø±Ø³ÛŒ/Ø¹Ø±Ø¨ÛŒ
                'q2' => $like2,  // Ù†Ø§Ù… Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ Ø§Ù†Ú¯Ù„ÛŒØ³ÛŒ
                'q3' => $like1,  // Ø´Ù…Ø§Ø±Ù‡ ØªÙ„ÙÙ† Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ ÙØ§Ø±Ø³ÛŒ/Ø¹Ø±Ø¨ÛŒ
                'q4' => $like2,  // Ø´Ù…Ø§Ø±Ù‡ ØªÙ„ÙÙ† Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ Ø§Ù†Ú¯Ù„ÛŒØ³ÛŒ
                'q5' => $like1,  // Ú©Ø¯ Ù…Ø¹Ø±Ù Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ ÙØ§Ø±Ø³ÛŒ/Ø¹Ø±Ø¨ÛŒ
                'q6' => $like2   // Ú©Ø¯ Ù…Ø¹Ø±Ù Ø¨Ø§ Ø§Ø¹Ø¯Ø§Ø¯ Ø§Ù†Ú¯Ù„ÛŒØ³ÛŒ
            ];
        }
        
        $sql .= " ORDER BY name ASC LIMIT 20";
        
        $db->query($sql, $params);
        $managers = $db->getAll() ?: [];
        
        foreach ($managers as $m) {
            $name = (string)($m['name'] ?? '');
            $phone = (string)($m['phone'] ?? '');
            $referralCode = (string)($m['referral_code'] ?? '');
            
            // Ø³Ø§Ø®Øª Ù…ØªÙ† Ù†Ù…Ø§ÛŒØ´ÛŒ Ø´Ø§Ù…Ù„ Ù†Ø§Ù…ØŒ Ø´Ù…Ø§Ø±Ù‡ ØªÙ„ÙÙ† Ùˆ Ú©Ø¯ Ù…Ø¹Ø±Ù
            $displayParts = [];
            if ($name) $displayParts[] = $name;
            if ($phone) $displayParts[] = $phone;
            if ($referralCode) $displayParts[] = 'Ú©Ø¯: ' . $referralCode;
            $displayParts[] = 'â­ ÙØ±ÙˆØ´ Ù…Ø³ØªÙ‚ÛŒÙ…';
            
            $displayText = implode(' - ', $displayParts);
            
            $results[] = [
                'id' => 'M_' . (int)$m['id'], // Ù¾ÛŒØ´ÙˆÙ†Ø¯ M_ Ø¨Ø±Ø§ÛŒ ØªØ´Ø®ÛŒØµ Ù…Ù†ÛŒØ¬Ø±
                'name' => $name,
                'phone' => $phone,
                'referral_code' => $referralCode,
                'manager_name' => 'â­ ÙØ±ÙˆØ´ Ù…Ø³ØªÙ‚ÛŒÙ…',
                'type' => 'manager',
                'is_direct_sale' => true,
                'display_text' => $displayText
            ];
        }
    }
    
    // Ø§Ø±Ø³Ø§Ù„ Ù¾Ø§Ø³Ø® Ù…ÙˆÙÙ‚
    http_response_code(200);
    $response = [
        'success' => true,
        'referrers' => $results,
        'total' => count($results),
        'source' => 'battery_1804',
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    // Log for debugging (only in development)
    if (isset($_GET['debug']) || (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'localhost') !== false)) {
        error_log('Battery API get_referrers response: ' . json_encode($response, JSON_UNESCAPED_UNICODE));
    }
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    
} catch (PDOException $e) {
    Utils::logSystem("Get Referrers API Database Error: " . $e->getMessage(), 'error');
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ø®Ø·Ø§ Ø¯Ø± Ø¯Ø³ØªØ±Ø³ÛŒ Ø¨Ù‡ Ø¯ÛŒØªØ§Ø¨ÛŒØ³',
        'error' => 'Database error'
    ]);
    
} catch (Exception $e) {
    Utils::logSystem("Get Referrers API Error: " . $e->getMessage(), 'error');
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ø®Ø·Ø§ÛŒ Ø³Ø±ÙˆØ±',
        'error' => 'Internal server error'
    ]);
}



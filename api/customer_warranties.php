<?php
/**
 * Battery 1804 - Customer Warranties API
 * 
 * Ø§ÛŒÙ† API Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ø®Ø±ÛŒØ¯Ù‡Ø§ Ùˆ Ú¯Ø§Ø±Ø§Ù†ØªÛŒâ€ŒÙ‡Ø§ÛŒ Ù…Ø´ØªØ±ÛŒØ§Ù† Ø±Ø§ Ø¨Ø±Ø§ÛŒ Ø³ÛŒØ³ØªÙ… Ù¾ÛŒÚ© ÙØ±Ø§Ù‡Ù… Ù…ÛŒâ€ŒÚ©Ù†Ø¯
 * 
 * Endpoint: POST /api/customer_warranties.php
 * 
 * Parameters:
 *   - national_code: Ú©Ø¯ Ù…Ù„ÛŒ Ù…Ø´ØªØ±ÛŒ (required)
 *   - api_key: Ú©Ù„ÛŒØ¯ API Ø¨Ø±Ø§ÛŒ Ø§Ø­Ø±Ø§Ø² Ù‡ÙˆÛŒØª (required)
 * 
 * Response: JSON
 */

header('Content-Type: application/json; charset=utf-8');
// Allow multiple origins (CORS for cross-origin requests)
// Local + production Peik domains
$allowedOrigins = [
    'http://peik-1804.test',
    'https://peik-1804.ir',
    'https://www.peik-1804.ir',
    'http://localhost:8000',
    'http://localhost',
    'https://localhost',
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

// Ø¯Ø± Ù…Ø­ÛŒØ· Production ÙÙ‚Ø· originâ€ŒÙ‡Ø§ÛŒ Ù…Ø¬Ø§Ø² Ø±Ø§ Ù‚Ø¨ÙˆÙ„ Ú©Ù†
if (in_array($origin, $allowedOrigins)) {
    header('Access-Control-Allow-Origin: ' . $origin);
} else {
    // Ø¯Ø± Ù…Ø­ÛŒØ· Development Ø§Ø¬Ø§Ø²Ù‡ Ù‡Ù…Ù‡ originâ€ŒÙ‡Ø§ (Ø¨Ø±Ø§ÛŒ ØªØ³Øª)
    // Ø¯Ø± Production Ø§ÛŒÙ† Ø®Ø· Ø±Ø§ Ø­Ø°Ù Ú©Ù†ÛŒØ¯ ÛŒØ§ throw error Ú©Ù†ÛŒØ¯
    $isProduction = $_SERVER['HTTP_HOST'] === 'battery-1804.ir' && isset($_SERVER['HTTPS']);
    if (!$isProduction) {
        header('Access-Control-Allow-Origin: *');
    }
}

header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Only POST requests are accepted.'
    ]);
    exit;
}

require_once dirname(__DIR__) . '/config.php';

// Load API configuration
$apiConfig = require_once dirname(__DIR__) . '/config_api.php';

// Load Rate Limiter
require_once __DIR__ . '/rate_limiter.php';

/**
 * ØªØ§Ø¨Ø¹ Ù„Ø§Ú¯ Ú©Ø±Ø¯Ù† Ø¯Ø±Ø®ÙˆØ§Ø³Øªâ€ŒÙ‡Ø§ÛŒ API
 */
function logApiRequest($data) {
    global $apiConfig;
    
    if (!$apiConfig['logging']['enabled']) {
        return;
    }
    
    $logDir = dirname(__DIR__) . '/logs';
    if (!file_exists($logDir)) {
        mkdir($logDir, 0755, true);
    }
    
    $logFile = $apiConfig['logging']['path'];
    $timestamp = date('Y-m-d H:i:s');
    $logData = sprintf(
        "[%s] IP: %s | National Code: %s | Status: %s | User-Agent: %s\n",
        $timestamp,
        $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        $data['national_code'] ?? 'N/A',
        $data['status'] ?? 'unknown',
        $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
    );
    
    file_put_contents($logFile, $logData, FILE_APPEND | LOCK_EX);
}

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

/**
 * ØªØ§Ø¨Ø¹ Ú©Ù…Ú©ÛŒ Ø¨Ø±Ø§ÛŒ ÙØ±Ù…Øª ØªØ§Ø±ÛŒØ®
 */
function formatDateForApi($date) {
    if (empty($date) || $date === '0000-00-00' || $date === null) {
        return null;
    }
    return $date;
}

/**
 * ØªØ§Ø¨Ø¹ Ú©Ù…Ú©ÛŒ Ø¨Ø±Ø§ÛŒ Ø¨Ø±Ø±Ø³ÛŒ ÙˆØ¶Ø¹ÛŒØª Ú¯Ø§Ø±Ø§Ù†ØªÛŒ
 */
function checkWarrantyStatusApi($warrantyDate) {
    if (!$warrantyDate || $warrantyDate === '0000-00-00' || empty($warrantyDate)) {
        return 'unknown';
    }
    
    try {
        // Ø¨Ø±Ø±Ø³ÛŒ Ø§ÛŒÙ†Ú©Ù‡ ØªØ§Ø±ÛŒØ® Ø´Ù…Ø³ÛŒ Ø§Ø³Øª (Ø³Ø§Ù„ >= 1400)
        if (strpos($warrantyDate, '/') !== false || strpos($warrantyDate, '-') !== false) {
            // Ø¬Ø¯Ø§Ú©Ù†Ù†Ø¯Ù‡ Ù…ÛŒâ€ŒØªÙˆØ§Ù†Ø¯ / ÛŒØ§ - Ø¨Ø§Ø´Ø¯
            $separator = strpos($warrantyDate, '/') !== false ? '/' : '-';
            $parts = explode($separator, $warrantyDate);
            
            if (count($parts) === 3 && (int)$parts[0] >= 1400) {
                // ØªØ§Ø±ÛŒØ® Ø´Ù…Ø³ÛŒ - Ù…Ù‚Ø§ÛŒØ³Ù‡ Ø³Ø§Ø¯Ù‡
                $today = JalaliDate::today('Y/m/d');
                // ØªØ¨Ø¯ÛŒÙ„ Ø¬Ø¯Ø§Ú©Ù†Ù†Ø¯Ù‡ Ø¨Ù‡ / Ø¨Ø±Ø§ÛŒ Ù…Ù‚Ø§ÛŒØ³Ù‡
                $warrantyDateNormalized = str_replace('-', '/', $warrantyDate);
                return strcmp($warrantyDateNormalized, $today) >= 0 ? 'active' : 'expired';
            }
        }
        
        // ØªØ§Ø±ÛŒØ® Ù…ÛŒÙ„Ø§Ø¯ÛŒ
        $warrantyTime = strtotime($warrantyDate);
        $currentTime = time();
        
        return $currentTime <= $warrantyTime ? 'active' : 'expired';
        
    } catch (Exception $e) {
        return 'unknown';
    }
}

/**
 * ØªØ¨Ø¯ÛŒÙ„ Ø§Ø¹Ø¯Ø§Ø¯ ÙØ§Ø±Ø³ÛŒ Ùˆ Ø¹Ø±Ø¨ÛŒ Ø¨Ù‡ Ø§Ù†Ú¯Ù„ÛŒØ³ÛŒ
 */
function convertPersianToEnglish($str) {
    if (empty($str)) {
        return '';
    }
    
    $persianNumbers = ['Û°', 'Û±', 'Û²', 'Û³', 'Û´', 'Ûµ', 'Û¶', 'Û·', 'Û¸', 'Û¹'];
    $arabicNumbers = ['Ù ', 'Ù¡', 'Ù¢', 'Ù£', 'Ù¤', 'Ù¥', 'Ù¦', 'Ù§', 'Ù¨', 'Ù©'];
    $englishNumbers = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    
    $result = (string) $str;
    for ($i = 0; $i < 10; $i++) {
        $result = str_replace($persianNumbers[$i], $englishNumbers[$i], $result);
        $result = str_replace($arabicNumbers[$i], $englishNumbers[$i], $result);
    }
    
    return $result;
}

// Ø¯Ø±ÛŒØ§ÙØª Ø¯Ø§Ø¯Ù‡â€ŒÙ‡Ø§
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Ø§Ú¯Ø± JSON Ù†Ø¨ÙˆØ¯ØŒ Ø§Ø² POST Ø§Ø³ØªÙØ§Ø¯Ù‡ Ú©Ù†
if (!$data) {
    $data = $_POST;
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

// Ø¨Ø±Ø±Ø³ÛŒ Rate Limit (Ø§Ú¯Ø± ÙØ¹Ø§Ù„ Ø¨Ø§Ø´Ø¯)
if ($apiConfig['rate_limit']['enabled']) {
    $rateLimiter = new RateLimiter(
        $apiConfig['rate_limit']['max_requests'],
        $apiConfig['rate_limit']['time_window']
    );
    
    $identifier = $_SERVER['REMOTE_ADDR'];
    $rateCheck = $rateLimiter->check($identifier);
    
    // Set rate limit headers
    header('X-RateLimit-Limit: ' . $rateCheck['limit']);
    header('X-RateLimit-Remaining: ' . ($rateCheck['remaining'] ?? 0));
    
    if (!$rateCheck['allowed']) {
        header('X-RateLimit-Reset: ' . $rateCheck['reset_at']);
        
        logApiRequest([
            'national_code' => 'N/A',
            'status' => 'rate_limited'
        ]);
        
        http_response_code(429);
        echo json_encode([
            'success' => false,
            'message' => 'Too many requests. Please try again later.',
            'retry_after' => $rateCheck['reset_at'] - time()
        ]);
        exit;
    }
}

// Ø¨Ø±Ø±Ø³ÛŒ API Key
$apiKey = $data['api_key'] ?? $_SERVER['HTTP_X_API_KEY'] ?? '';

if (empty($apiKey) || !validateApiKey($apiKey)) {
    logApiRequest([
        'national_code' => $data['national_code'] ?? 'N/A',
        'status' => 'unauthorized'
    ]);
    
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized: Invalid or missing API key'
    ]);
    exit;
}

// Ø¨Ø±Ø±Ø³ÛŒ Ú©Ø¯ Ù…Ù„ÛŒ
$nationalCode = isset($data['national_code']) ? trim($data['national_code']) : '';

if (empty($nationalCode)) {
    logApiRequest([
        'national_code' => 'empty',
        'status' => 'bad_request'
    ]);
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Ú©Ø¯ Ù…Ù„ÛŒ Ø§Ù„Ø²Ø§Ù…ÛŒ Ø§Ø³Øª'
    ]);
    exit;
}

// ØªØ¨Ø¯ÛŒÙ„ Ø§Ø¹Ø¯Ø§Ø¯ ÙØ§Ø±Ø³ÛŒ Ùˆ Ø¹Ø±Ø¨ÛŒ Ø¨Ù‡ Ø§Ù†Ú¯Ù„ÛŒØ³ÛŒ
$nationalCode = convertPersianToEnglish($nationalCode);

// Ø§Ø¹ØªØ¨Ø§Ø±Ø³Ù†Ø¬ÛŒ Ú©Ø¯ Ù…Ù„ÛŒ (10 Ø±Ù‚Ù…)
if (!preg_match('/^\d{10}$/', $nationalCode)) {
    logApiRequest([
        'national_code' => $nationalCode,
        'status' => 'invalid_national_code'
    ]);
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'ÙØ±Ù…Øª Ú©Ø¯ Ù…Ù„ÛŒ Ù†Ø§Ù…Ø¹ØªØ¨Ø± Ø§Ø³Øª'
    ]);
    exit;
}

try {
    $db = Database::getInstance();
    
    // Ø¬Ø³ØªØ¬ÙˆÛŒ Ù…Ø´ØªØ±ÛŒ Ø¨Ø§ Ú©Ø¯ Ù…Ù„ÛŒ
    $db->query("
        SELECT 
            id,
            name,
            phone,
            national_id,
            address,
            invoice_number,
            purchase_date,
            warranty_date,
            new_battery_type,
            new_battery_ampere,
            battery_serial_number,
            total_amount,
            discount_amount,
            payment_cash,
            payment_card,
            payment_check,
            payment_credit,
            used_battery_received,
            used_battery_desc,
            notes,
            created_at
        FROM customers
        WHERE national_id = :national_code
        ORDER BY purchase_date DESC, created_at DESC
    ", ['national_code' => $nationalCode]);
    
    $customers = $db->getAll();
    
    if (empty($customers)) {
        logApiRequest([
            'national_code' => $nationalCode,
            'status' => 'not_found'
        ]);
        
        echo json_encode([
            'success' => true,
            'has_data' => false,
            'message' => 'Ù‡ÛŒÚ† Ø®Ø±ÛŒØ¯ÛŒ Ø¨Ø§ Ø§ÛŒÙ† Ú©Ø¯ Ù…Ù„ÛŒ ÛŒØ§ÙØª Ù†Ø´Ø¯',
            'customer' => null,
            'purchases' => [],
            'total_purchases' => 0,
            'active_warranties' => 0
        ]);
        exit;
    }
    
    // Ø¯Ø±ÛŒØ§ÙØª ID Ù‡Ø§ÛŒ Ù…Ø´ØªØ±ÛŒØ§Ù† Ø¨Ø±Ø§ÛŒ Ø¬Ø³ØªØ¬ÙˆÛŒ Ø¢ÛŒØªÙ…â€ŒÙ‡Ø§
    $customerIds = array_map(function($c) { return (int)$c['id']; }, $customers);
    $placeholders = implode(',', array_fill(0, count($customerIds), '?'));
    
    // Ø¬Ø³ØªØ¬ÙˆÛŒ Ø¢ÛŒØªÙ…â€ŒÙ‡Ø§ÛŒ Ù‡Ø± Ù…Ø´ØªØ±ÛŒ Ø§Ø² Ø¬Ø¯ÙˆÙ„ customer_items
    $db->query("
        SELECT 
            ci.*,
            c.invoice_number,
            c.purchase_date as customer_purchase_date,
            c.created_at as customer_created_at
        FROM customer_items ci
        INNER JOIN customers c ON ci.customer_id = c.id
        WHERE ci.customer_id IN ({$placeholders})
        ORDER BY c.purchase_date DESC, c.created_at DESC, ci.id ASC
    ", $customerIds);
    
    $items = $db->getAll() ?: [];
    
    // Ú¯Ø±ÙˆÙ‡â€ŒØ¨Ù†Ø¯ÛŒ Ø¢ÛŒØªÙ…â€ŒÙ‡Ø§ Ø¨Ø± Ø§Ø³Ø§Ø³ customer_id
    $itemsByCustomer = [];
    foreach ($items as $item) {
        $customerId = (int)$item['customer_id'];
        if (!isset($itemsByCustomer[$customerId])) {
            $itemsByCustomer[$customerId] = [];
        }
        $itemsByCustomer[$customerId][] = $item;
    }
    
    // Ø¢Ù…Ø§Ø¯Ù‡â€ŒØ³Ø§Ø²ÛŒ Ø¯Ø§Ø¯Ù‡â€ŒÙ‡Ø§ÛŒ Ø®Ø±ÙˆØ¬ÛŒ
    $formattedPurchases = [];
    $activeWarrantiesCount = 0;
    
    foreach ($customers as $customer) {
        $customerId = (int)$customer['id'];
        $customerItems = $itemsByCustomer[$customerId] ?? [];
        
        // Ù…Ø­Ø§Ø³Ø¨Ù‡ Ù‚ÛŒÙ…Øª Ú©Ù„ ÙØ§Ú©ØªÙˆØ± (ÛŒÚ© Ø¨Ø§Ø± Ø¨Ø±Ø§ÛŒ Ù‡Ù…Ù‡ Ø¢ÛŒØªÙ…â€ŒÙ‡Ø§)
        $invoiceTotalAmount = (float)($customer['total_amount'] ?? 0);
        $invoiceDiscountAmount = (float)($customer['discount_amount'] ?? 0);
        $invoiceFinalAmount = $invoiceTotalAmount - $invoiceDiscountAmount;
        
        // Ù…Ø­Ø§Ø³Ø¨Ù‡ Ù…Ø¬Ù…ÙˆØ¹ Ù‚ÛŒÙ…Øª Ù‡Ù…Ù‡ Ø¢ÛŒØªÙ…â€ŒÙ‡Ø§ Ø¨Ø±Ø§ÛŒ ØªÙˆØ²ÛŒØ¹ Ù‚ÛŒÙ…Øª Ú©Ù„
        $totalItemsPrice = 0;
        if (!empty($customerItems)) {
            foreach ($customerItems as $item) {
                $itemPrice = (float)($item['price'] ?? 0);
                $itemQuantity = max(1, (int)($item['quantity'] ?? 1));
                $totalItemsPrice += ($itemPrice * $itemQuantity);
            }
        }
        
        // Ø§Ú¯Ø± Ø¢ÛŒØªÙ…â€ŒÙ‡Ø§ÛŒÛŒ Ø¯Ø± customer_items ÙˆØ¬ÙˆØ¯ Ø¯Ø§Ø±Ø¯ØŒ Ø¨Ø±Ø§ÛŒ Ù‡Ø± Ø¢ÛŒØªÙ… ÛŒÚ© Ø±Ú©ÙˆØ±Ø¯ Ø¬Ø¯Ø§Ú¯Ø§Ù†Ù‡ Ø§ÛŒØ¬Ø§Ø¯ Ú©Ù†
        if (!empty($customerItems)) {
            foreach ($customerItems as $item) {
                // Ø§Ø³ØªÙØ§Ø¯Ù‡ Ø§Ø² warranty_date Ø§Ø² Ø¢ÛŒØªÙ…ØŒ Ø§Ú¯Ø± Ù…ÙˆØ¬ÙˆØ¯ Ù†Ø¨Ø§Ø´Ø¯ Ø§Ø² customer Ø§Ø³ØªÙØ§Ø¯Ù‡ Ú©Ù†
                $warrantyDate = !empty($item['warranty_date']) ? $item['warranty_date'] : $customer['warranty_date'];
                $warrantyStatus = checkWarrantyStatusApi($warrantyDate);
                
                if ($warrantyStatus === 'active') {
                    $activeWarrantiesCount++;
                }
                
                // Ù…Ø­Ø§Ø³Ø¨Ù‡ Ù…Ø¨Ù„Øº Ø¨Ø±Ø§ÛŒ Ø§ÛŒÙ† Ø¢ÛŒØªÙ…
                $itemPrice = (float)($item['price'] ?? 0);
                $itemQuantity = max(1, (int)($item['quantity'] ?? 1));
                $itemTotalPrice = $itemPrice * $itemQuantity;
                
                // ØªÙˆØ²ÛŒØ¹ Ù‚ÛŒÙ…Øª Ú©Ù„ ÙØ§Ú©ØªÙˆØ± Ø¨Ø± Ø§Ø³Ø§Ø³ Ù†Ø³Ø¨Øª Ù‚ÛŒÙ…Øª Ø§ÛŒÙ† Ø¢ÛŒØªÙ…
                $itemInvoiceTotal = 0;
                $itemInvoiceFinal = 0;
                if ($totalItemsPrice > 0) {
                    $ratio = $itemTotalPrice / $totalItemsPrice;
                    $itemInvoiceTotal = $invoiceTotalAmount * $ratio;
                    $itemInvoiceFinal = $invoiceFinalAmount * $ratio;
                } else {
                    // Ø§Ú¯Ø± Ù…Ø¬Ù…ÙˆØ¹ Ù‚ÛŒÙ…Øª Ø¢ÛŒØªÙ…â€ŒÙ‡Ø§ ØµÙØ± Ø§Ø³ØªØŒ Ù‚ÛŒÙ…Øª Ú©Ù„ Ø±Ø§ Ø¨Ù‡ Ø·ÙˆØ± Ù…Ø³Ø§ÙˆÛŒ ØªÙ‚Ø³ÛŒÙ… Ú©Ù†
                    $itemInvoiceTotal = $invoiceTotalAmount / count($customerItems);
                    $itemInvoiceFinal = $invoiceFinalAmount / count($customerItems);
                }
                
                // Ø¨Ø±Ø§ÛŒ Ù‡Ø± Ø¢ÛŒØªÙ… ÛŒÚ© Ø±Ú©ÙˆØ±Ø¯ Ø¬Ø¯Ø§Ú¯Ø§Ù†Ù‡ Ø§ÛŒØ¬Ø§Ø¯ Ú©Ù† (Ù‡Ø± Ø¨Ø§Ø·Ø±ÛŒ ÛŒÚ© Ø±Ú©ÙˆØ±Ø¯)
                $formattedPurchases[] = [
                    'id' => (int)$customer['id'],
                    'item_id' => (int)$item['id'],
                    'invoice_number' => $customer['invoice_number'] ?? 'Ø«Ø¨Øª Ù†Ø´Ø¯Ù‡',
                    
                    // Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ù…Ø´ØªØ±ÛŒ
                    'customer_name' => $customer['name'] ?? '',
                    'national_id' => $customer['national_id'] ?? '',
                    'phone' => $customer['phone'] ?? '',
                    'address' => $customer['address'] ?? '',
                    
                    // Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ø¨Ø§Ø·Ø±ÛŒ Ø§Ø² Ø¢ÛŒØªÙ…
                    'battery_type' => !empty($item['item_name']) ? $item['item_name'] : ($customer['new_battery_type'] ?? 'Ø«Ø¨Øª Ù†Ø´Ø¯Ù‡'),
                    'battery_ampere' => !empty($item['ampere']) ? $item['ampere'] : ($customer['new_battery_ampere'] ?? 'Ø«Ø¨Øª Ù†Ø´Ø¯Ù‡'),
                    'battery_serial' => !empty($item['serial_number']) ? $item['serial_number'] : ($customer['battery_serial_number'] ?? 'Ø«Ø¨Øª Ù†Ø´Ø¯Ù‡'),
                    'quantity' => $itemQuantity,
                    
                    // ØªØ§Ø±ÛŒØ®â€ŒÙ‡Ø§
                    'purchase_date' => formatDateForApi($customer['purchase_date']),
                    'warranty_date' => formatDateForApi($warrantyDate),
                    
                    // Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ù…Ø§Ù„ÛŒ
                    // Ù‚ÛŒÙ…Øª Ø§ÛŒÙ† Ø¢ÛŒØªÙ… (Ù‚ÛŒÙ…Øª ÙˆØ§Ø­Ø¯ * ØªØ¹Ø¯Ø§Ø¯)
                    'item_price' => $itemPrice,
                    'item_total_price' => $itemTotalPrice,
                    // Ù‚ÛŒÙ…Øª Ú©Ù„ ÙØ§Ú©ØªÙˆØ± (ØªÙˆØ²ÛŒØ¹ Ø´Ø¯Ù‡ Ø¨Ø±Ø§ÛŒ Ø§ÛŒÙ† Ø¢ÛŒØªÙ…)
                    'total_amount' => round($itemInvoiceTotal),
                    'discount_amount' => round($itemInvoiceTotal - $itemInvoiceFinal),
                    'final_amount' => round($itemInvoiceFinal),
                    // Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ù¾Ø±Ø¯Ø§Ø®Øª (ØªÙˆØ²ÛŒØ¹ Ø´Ø¯Ù‡)
                    'payment_cash' => round((float)($customer['payment_cash'] ?? 0) * ($totalItemsPrice > 0 ? ($itemTotalPrice / $totalItemsPrice) : (1 / count($customerItems)))),
                    'payment_card' => round((float)($customer['payment_card'] ?? 0) * ($totalItemsPrice > 0 ? ($itemTotalPrice / $totalItemsPrice) : (1 / count($customerItems)))),
                    'payment_check' => round((float)($customer['payment_check'] ?? 0) * ($totalItemsPrice > 0 ? ($itemTotalPrice / $totalItemsPrice) : (1 / count($customerItems)))),
                    'payment_credit' => round((float)($customer['payment_credit'] ?? 0) * ($totalItemsPrice > 0 ? ($itemTotalPrice / $totalItemsPrice) : (1 / count($customerItems)))),
                    // Ù‚ÛŒÙ…Øª Ú©Ù„ ÙØ§Ú©ØªÙˆØ± (Ø¨Ø±Ø§ÛŒ Ù†Ù…Ø§ÛŒØ´ Ø¯Ø± customer-panel)
                    'invoice_total_amount' => $invoiceTotalAmount,
                    'invoice_final_amount' => $invoiceFinalAmount,
                    
                    // ÙˆØ¶Ø¹ÛŒØª Ú¯Ø§Ø±Ø§Ù†ØªÛŒ
                    'warranty_status' => $warrantyStatus,
                    
                    // Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ø§Ø¶Ø§ÙÛŒ
                    'used_battery_received' => $customer['used_battery_received'] ?? '',
                    'used_battery_desc' => $customer['used_battery_desc'] ?? '',
                    'notes' => $customer['notes'] ?? '',
                    'created_at' => formatDateForApi($customer['created_at'])
                ];
            }
        } else {
            // Ø§Ú¯Ø± Ø¢ÛŒØªÙ…ÛŒ ÙˆØ¬ÙˆØ¯ Ù†Ø¯Ø§Ø±Ø¯ØŒ Ø§Ø² Ø¯Ø§Ø¯Ù‡â€ŒÙ‡Ø§ÛŒ customer Ø§Ø³ØªÙØ§Ø¯Ù‡ Ú©Ù† (Ø³Ø§Ø²Ú¯Ø§Ø±ÛŒ Ø¨Ø§ Ø¯Ø§Ø¯Ù‡â€ŒÙ‡Ø§ÛŒ Ù‚Ø¯ÛŒÙ…ÛŒ)
            $warrantyStatus = checkWarrantyStatusApi($customer['warranty_date']);
            
            if ($warrantyStatus === 'active') {
                $activeWarrantiesCount++;
            }
            
            // Ù…Ø­Ø§Ø³Ø¨Ù‡ Ù…Ø¨Ù„Øº Ù†Ù‡Ø§ÛŒÛŒ
            $totalAmount = (float)($customer['total_amount'] ?? 0);
            $discountAmount = (float)($customer['discount_amount'] ?? 0);
            $finalAmount = $totalAmount - $discountAmount;
            
            $formattedPurchases[] = [
                'id' => (int)$customer['id'],
                'invoice_number' => $customer['invoice_number'] ?? 'Ø«Ø¨Øª Ù†Ø´Ø¯Ù‡',
                
                // Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ù…Ø´ØªØ±ÛŒ
                'customer_name' => $customer['name'] ?? '',
                'national_id' => $customer['national_id'] ?? '',
                'phone' => $customer['phone'] ?? '',
                'address' => $customer['address'] ?? '',
                
                // Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ø¨Ø§Ø·Ø±ÛŒ
                'battery_type' => $customer['new_battery_type'] ?? 'Ø«Ø¨Øª Ù†Ø´Ø¯Ù‡',
                'battery_ampere' => $customer['new_battery_ampere'] ?? 'Ø«Ø¨Øª Ù†Ø´Ø¯Ù‡',
                'battery_serial' => $customer['battery_serial_number'] ?? 'Ø«Ø¨Øª Ù†Ø´Ø¯Ù‡',
                
                // ØªØ§Ø±ÛŒØ®â€ŒÙ‡Ø§
                'purchase_date' => formatDateForApi($customer['purchase_date']),
                'warranty_date' => formatDateForApi($customer['warranty_date']),
                
                // Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ù…Ø§Ù„ÛŒ
                'total_amount' => $totalAmount,
                'discount_amount' => $discountAmount,
                'final_amount' => $finalAmount,
                'payment_cash' => (float)($customer['payment_cash'] ?? 0),
                'payment_card' => (float)($customer['payment_card'] ?? 0),
                'payment_check' => (float)($customer['payment_check'] ?? 0),
                'payment_credit' => (float)($customer['payment_credit'] ?? 0),
                
                // ÙˆØ¶Ø¹ÛŒØª Ú¯Ø§Ø±Ø§Ù†ØªÛŒ
                'warranty_status' => $warrantyStatus,
                
                // Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ø§Ø¶Ø§ÙÛŒ
                'used_battery_received' => $customer['used_battery_received'] ?? '',
                'used_battery_desc' => $customer['used_battery_desc'] ?? '',
                'notes' => $customer['notes'] ?? '',
                'created_at' => formatDateForApi($customer['created_at'])
            ];
        }
    }
    
    // Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ù…Ø´ØªØ±ÛŒ Ø§Ø² Ø§ÙˆÙ„ÛŒÙ† Ø±Ú©ÙˆØ±Ø¯
    $firstCustomer = $customers[0];
    $customerInfo = [
        'name' => $firstCustomer['name'] ?? '',
        'national_id' => $firstCustomer['national_id'] ?? '',
        'phone' => $firstCustomer['phone'] ?? '',
        'address' => $firstCustomer['address'] ?? ''
    ];
    
    logApiRequest([
        'national_code' => $nationalCode,
        'status' => 'success',
        'purchases_count' => count($formattedPurchases)
    ]);
    
    // Ø§Ø±Ø³Ø§Ù„ Ù¾Ø§Ø³Ø® Ù…ÙˆÙÙ‚
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'has_data' => true,
        'customer' => $customerInfo,
        'purchases' => $formattedPurchases,
        'total_purchases' => count($formattedPurchases),
        'active_warranties' => $activeWarrantiesCount,
        'source' => 'battery_1804',
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    
} catch (PDOException $e) {
    logApiRequest([
        'national_code' => $nationalCode,
        'status' => 'database_error',
        'error' => $e->getMessage()
    ]);
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ø®Ø·Ø§ Ø¯Ø± Ø¯Ø³ØªØ±Ø³ÛŒ Ø¨Ù‡ Ø¯ÛŒØªØ§Ø¨ÛŒØ³',
        'error' => 'Database error'
    ]);
    
} catch (Exception $e) {
    logApiRequest([
        'national_code' => $nationalCode,
        'status' => 'server_error',
        'error' => $e->getMessage()
    ]);
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ø®Ø·Ø§ÛŒ Ø³Ø±ÙˆØ±',
        'error' => 'Internal server error'
    ]);
}



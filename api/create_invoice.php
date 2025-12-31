<?php
/**
 * Battery 1804 - Create Invoice from Peik-1804 API
 * 
 * Ø§ÛŒÙ† API ÙØ§Ú©ØªÙˆØ±Ù‡Ø§ÛŒ Ø§Ø±Ø³Ø§Ù„ÛŒ Ø§Ø² Ø³ÛŒØ³ØªÙ… Ù¾ÛŒÚ© Ø±Ø§ Ø¯Ø±ÛŒØ§ÙØª Ùˆ Ø«Ø¨Øª Ù…ÛŒâ€ŒÚ©Ù†Ø¯
 * Ùˆ Ø³ÛŒØ³ØªÙ… Ú©Ù…ÛŒØ³ÛŒÙˆÙ†/Ù…Ø¹Ø±Ù Ø±Ø§ Ø¨Ù‡ ØµÙˆØ±Øª Ø®ÙˆØ¯Ú©Ø§Ø± Ø§Ø¬Ø±Ø§ Ù…ÛŒâ€ŒÚ©Ù†Ø¯
 * 
 * Endpoint: POST /api/create_invoice.php
 * 
 * Parameters (JSON):
 *   - api_key: Ú©Ù„ÛŒØ¯ API (required)
 *   - customer: { name, phone, national_id, address }
 *   - invoice: { total_amount, discount_amount, purchase_date, warranty_date, notes }
 *   - battery: { new_battery_ampere, new_battery_type, battery_serial_number }
 *   - payment: { payment_cash, payment_card, payment_check, payment_credit }
 *   - referrer_id: ID Ù…Ø¹Ø±Ù ÛŒØ§ M_XXX Ø¨Ø±Ø§ÛŒ Ù…Ù†ÛŒØ¬Ø± (optional)
 *   - peik_order_id: ID Ø³ÙØ§Ø±Ø´ Ø¯Ø± Ø³ÛŒØ³ØªÙ… Ù¾ÛŒÚ© (optional)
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
require_once dirname(__DIR__) . '/services/AccountingInvoiceService.php';
require_once dirname(__DIR__) . '/services/CustomerItemService.php';
require_once dirname(__DIR__) . '/includes/SMSHelper.php';
require_once dirname(__DIR__) . '/api.php';

// Load API configuration
$apiConfig = require_once dirname(__DIR__) . '/config_api.php';

function databaseIsInTransaction($db): bool {
    if (!isset($db) || !is_object($db)) {
        return false;
    }

    if (!method_exists($db, 'inTransaction')) {
        return false;
    }

    try {
        return $db->inTransaction();
    } catch (\Throwable $e) {
        Utils::logSystem("Create Invoice API unable to detect transaction state: " . $e->getMessage(), 'warning');
        return false;
    }
}

function rollbackSafely($db): void {
    if (!isset($db) || !is_object($db) || !method_exists($db, 'rollback')) {
        return;
    }

    try {
        $db->rollback();
    } catch (\Throwable $e) {
        Utils::logSystem("Create Invoice API rollback failed: " . $e->getMessage(), 'warning');
    }
}

function convertEasternDigitsToEnglish(string $value): string {
    $map = [
        'Û°' => '0', 'Û±' => '1', 'Û²' => '2', 'Û³' => '3', 'Û´' => '4',
        'Ûµ' => '5', 'Û¶' => '6', 'Û·' => '7', 'Û¸' => '8', 'Û¹' => '9',
        'Ù ' => '0', 'Ù¡' => '1', 'Ù¢' => '2', 'Ù£' => '3', 'Ù¤' => '4',
        'Ù¥' => '5', 'Ù¦' => '6', 'Ù§' => '7', 'Ù¨' => '8', 'Ù©' => '9'
    ];

    return strtr($value, $map);
}

function normalizeBatteryAmpereValue($value): ?string {
    if ($value === null) {
        return null;
    }

    $value = trim(convertEasternDigitsToEnglish((string)$value));
    if ($value === '') {
        return null;
    }

    $digitsOnly = preg_replace('/[^0-9]/', '', $value);
    if ($digitsOnly === '') {
        return null;
    }

    // Remove leading zeros while keeping at least one digit
    $normalized = ltrim($digitsOnly, '0');
    if ($normalized === '') {
        $normalized = '0';
    }

    return $normalized;
}

function truncateStringValue($value, int $maxLength = 191): ?string {
    if ($value === null) {
        return null;
    }

    $value = (string)$value;
    if ($value === '') {
        return $value;
    }

    if ($maxLength <= 0) {
        return $value;
    }

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength);
    }

    return substr($value, 0, $maxLength);
}

/**
 * ØªØ§Ø¨Ø¹ ØªØ¨Ø¯ÛŒÙ„ ØªØ§Ø±ÛŒØ® Ø¨Ù‡ ÙØ±Ù…Øª Ø§Ø³ØªØ§Ù†Ø¯Ø§Ø±Ø¯ Ø´Ù…Ø³ÛŒ
 */
function toStandardJalaliFormat($dateStr) {
    if (empty($dateStr)) return null;
    $parts = explode('/', $dateStr);
    if (count($parts) === 3) {
        if (strlen($parts[0]) <= 2) { // DD/MM/YYYY
            return $parts[2] . '/' . $parts[1] . '/' . $parts[0];
        } else { // YYYY/MM/DD
            return $dateStr;
        }
    }
    return $dateStr;
}

/**
 * Normalize numeric values (prices, discounts) coming as strings.
 */
function normalizeAmount($value) {
    if ($value === '' || $value === null) {
        return 0;
    }
    if (is_numeric($value)) {
        return (int)$value;
    }
    $clean = str_replace(',', '', $value);
    return (int)filter_var($clean, FILTER_SANITIZE_NUMBER_INT) ?: 0;
}

/**
 * ØªØ¹ÛŒÛŒÙ† Ù†Ø§Ù… Ùˆ Ù†Ù‚Ø´ ØµØ§Ø­Ø¨ Ú©ÛŒÙ Ù¾ÙˆÙ„ Ø¨Ø±Ø§ÛŒ Ø°Ø®ÛŒØ±Ù‡ Ø¯Ø± user_wallets
 */
function resolveWalletIdentity(Database $db, $userId, $userName = null, $userRole = null)
{
    $resolvedName = $userName;
    $resolvedRole = $userRole;
    
    if (empty($userId)) {
        return [null, null];
    }
    
    if (!$resolvedRole || !$resolvedName) {
        $db->query("SELECT name FROM users WHERE id = :id AND role = 'manager' LIMIT 1", ['id' => $userId]);
        $manager = $db->getOne();
        if ($manager) {
            $resolvedName = $resolvedName ?: $manager['name'];
            $resolvedRole = 'manager';
        } else {
            $db->query("SELECT name FROM referrers WHERE id = :id LIMIT 1", ['id' => $userId]);
            $referrer = $db->getOne();
            if ($referrer) {
                $resolvedName = $resolvedName ?: $referrer['name'];
                $resolvedRole = 'introducer';
            }
        }
    }
    
    return [$resolvedName, $resolvedRole];
}

/**
 * Ø§ÙØ²Ø§ÛŒØ´ Ù…ÙˆØ¬ÙˆØ¯ÛŒ Ú©ÛŒÙ Ù¾ÙˆÙ„ Ùˆ Ø´Ù…Ø§Ø±Ù†Ø¯Ù‡ ÙØ±ÙˆØ´ Ú©Ø§Ø±Ø¨Ø±
 */
/**
 * Ø¨Ù‡â€ŒØ±ÙˆØ²Ø±Ø³Ø§Ù†ÛŒ pending_sales_count Ø¨Ø±Ø§ÛŒ Ù…Ø¹Ø±Ù ÛŒØ§ Ù…Ù†ÛŒØ¬Ø± (Ù‡Ù…ÛŒØ´Ù‡ØŒ Ø­ØªÛŒ Ø§Ú¯Ø± Ú©Ù…ÛŒØ³ÛŒÙˆÙ† ØºÛŒØ±ÙØ¹Ø§Ù„ Ø¨Ø§Ø´Ø¯)
 *
 * @param Database $db
 * @param int $userId
 * @param int $count ØªØ¹Ø¯Ø§Ø¯ Ø¨Ø§Ø·Ø±ÛŒâ€ŒÙ‡Ø§ (Ù¾ÛŒØ´â€ŒÙØ±Ø¶ 1)
 * @return void
 */
function incrementPendingSalesCount(Database $db, $userId, $count = 1, $userName = null, $userRole = null)
{
    if (empty($userId) || $count <= 0) {
        return;
    }
    
    $count = max(1, (int)$count);
    [$resolvedName, $resolvedRole] = resolveWalletIdentity($db, $userId, $userName, $userRole);
    
    $db->query("
        INSERT INTO user_wallets (
            user_id, user_name, user_role, pending_sales_count, lifetime_sales_count, created_at, updated_at
        ) VALUES (
            :user_id, :user_name, :user_role, :count_insert, :count_insert2, NOW(), NOW()
        )
        ON DUPLICATE KEY UPDATE 
            user_name = COALESCE(:user_name_update, user_name),
            user_role = COALESCE(:user_role_update, user_role),
            pending_sales_count = pending_sales_count + :count_update,
            lifetime_sales_count = lifetime_sales_count + :count_update2,
            updated_at = NOW()
    ", [
        'user_id' => $userId,
        'user_name' => $resolvedName,
        'user_role' => $resolvedRole,
        'count_insert' => $count,
        'count_insert2' => $count,
        'count_update' => $count,
        'count_update2' => $count,
        'user_name_update' => $resolvedName,
        'user_role_update' => $resolvedRole,
    ]);
}

function incrementUserWallet(Database $db, $userId, $amount, int $count = 1, $userName = null, $userRole = null) {
    $count = max(1, (int)$count);
    [$resolvedName, $resolvedRole] = resolveWalletIdentity($db, $userId, $userName, $userRole);
    $db->query("
        SELECT 
            COALESCE(balance, 0) AS balance,
            COALESCE(pending_sales_count, 0) AS pending_sales_count,
            COALESCE(lifetime_sales_count, 0) AS lifetime_sales_count,
            COALESCE(notified_count_milestone, 0) AS notified_count_milestone
        FROM user_wallets
        WHERE user_id = :user_id
        FOR UPDATE
    ", ['user_id' => $userId]);

    $previous = $db->getOne() ?: [
        'balance' => 0,
        'pending_sales_count' => 0,
        'lifetime_sales_count' => 0,
        'notified_count_milestone' => 0
    ];

    $db->query("
        INSERT INTO user_wallets (
            user_id, user_name, user_role, balance, pending_sales_count, lifetime_sales_count, notified_count_milestone, created_at, updated_at
        ) VALUES (
            :user_id, :user_name, :user_role, :balance_insert, :count_insert, :count_insert, 0, NOW(), NOW()
        )
        ON DUPLICATE KEY UPDATE 
            user_name = COALESCE(:user_name_update, user_name),
            user_role = COALESCE(:user_role_update, user_role),
            balance = balance + :balance_update,
            pending_sales_count = pending_sales_count + :count_update,
            lifetime_sales_count = lifetime_sales_count + :count_update,
            updated_at = NOW()
    ", [
        'user_id' => $userId,
        'user_name' => $resolvedName,
        'user_role' => $resolvedRole,
        'balance_insert' => $amount,
        'balance_update' => $amount,
        'count_insert' => $count,
        'count_update' => $count,
        'user_name_update' => $resolvedName,
        'user_role_update' => $resolvedRole,
    ]);

    $db->query("
        SELECT 
            balance,
            pending_sales_count,
            lifetime_sales_count,
            notified_count_milestone
        FROM user_wallets
        WHERE user_id = :user_id
    ", ['user_id' => $userId]);

    $current = $db->getOne() ?: $previous;

$step = defined('SETTLEMENT_COUNT_STEP') ? max(1, (int)SETTLEMENT_COUNT_STEP) : 5;
$oldPending = (int)($previous['pending_sales_count'] ?? 0);
$newPending = (int)($current['pending_sales_count'] ?? 0);
$prevMilestoneRaw = (int)($previous['notified_count_milestone'] ?? 0);

$milestoneThresholds = defined('SETTLEMENT_ALERT_THRESHOLDS')
    ? array_filter(array_map('intval', explode(',', SETTLEMENT_ALERT_THRESHOLDS)))
    : [5, 10, 15, 20];
$milestoneThresholds = array_values(array_unique(array_filter($milestoneThresholds, function ($value) {
    return $value > 0;
})));
sort($milestoneThresholds);

$prevMilestone = $prevMilestoneRaw;
if (!empty($milestoneThresholds) && $prevMilestoneRaw > 0 && $prevMilestoneRaw <= 4) {
    $converted = $prevMilestoneRaw * $step;
    if (in_array($converted, $milestoneThresholds, true)) {
        $prevMilestone = $converted;
    }
}

$milestoneTriggered = false;
$triggeredMilestoneValue = null;
foreach ($milestoneThresholds as $threshold) {
    if ($newPending >= $threshold && $threshold > $prevMilestone) {
        $milestoneTriggered = true;
        $triggeredMilestoneValue = $threshold;
        break;
    }
}

if ($milestoneTriggered) {
    $db->query("
        UPDATE user_wallets
        SET notified_count_milestone = :milestone
        WHERE user_id = :user_id
    ", [
        'milestone' => $triggeredMilestoneValue,
        'user_id' => $userId
    ]);
}

    return [
        'previous' => $previous,
        'current' => $current,
        'milestone_triggered' => $milestoneTriggered,
    'milestone_value' => $triggeredMilestoneValue,
    'pending_count' => $newPending,
    'step_size' => $step
    ];
}

/**
 * Ø¨Ø±Ø±Ø³ÛŒ API Key
 */
function validateApiKey($apiKey) {
    global $apiConfig;
    return in_array($apiKey, $apiConfig['api_keys']);
}

// Ø¯Ø±ÛŒØ§ÙØª Ø¯Ø§Ø¯Ù‡â€ŒÙ‡Ø§
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Ø§Ú¯Ø± JSON Ù†Ø¨ÙˆØ¯ØŒ Ø§Ø² POST Ø§Ø³ØªÙØ§Ø¯Ù‡ Ú©Ù†
if (!$data) {
    $data = $_POST;
}

// Ø¨Ø±Ø±Ø³ÛŒ API Key
$apiKey = $data['api_key'] ?? $_SERVER['HTTP_X_API_KEY'] ?? '';

if (empty($apiKey) || !validateApiKey($apiKey)) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized: Invalid or missing API key'
    ]);
    exit;
}

// Ø§Ø¹ØªØ¨Ø§Ø±Ø³Ù†Ø¬ÛŒ Ø¯Ø§Ø¯Ù‡â€ŒÙ‡Ø§ÛŒ ÙˆØ±ÙˆØ¯ÛŒ
$customer = $data['customer'] ?? [];
$invoice = $data['invoice'] ?? [];
$battery = $data['battery'] ?? [];
$payment = $data['payment'] ?? [];
$productsInput = $data['products'] ?? [];

$name = Utils::sanitize($customer['name'] ?? '');
$phone = Utils::sanitize($customer['phone'] ?? '');
$nationalId = !empty($customer['national_id']) ? convertEasternDigitsToEnglish(Utils::sanitize($customer['national_id'])) : '';
$address = Utils::sanitize($customer['address'] ?? '');
$vehicleCode = Utils::sanitize($customer['vehicle_code'] ?? ($data['vehicle_code'] ?? ''));

$totalAmount = normalizeAmount($invoice['total_amount'] ?? 0);
$discountAmount = normalizeAmount($invoice['discount_amount'] ?? 0);
$purchaseDate = !empty($invoice['purchase_date']) ? toStandardJalaliFormat(Utils::sanitize($invoice['purchase_date'])) : JalaliDate::today('Y/m/d');
$warrantyDate = !empty($invoice['warranty_date']) ? toStandardJalaliFormat(Utils::sanitize($invoice['warranty_date'])) : null;
$notes = Utils::sanitize($invoice['notes'] ?? '') . (!empty($data['peik_order_id']) ? ' [Ø³ÙØ§Ø±Ø´ Ù¾ÛŒÚ©: ' . $data['peik_order_id'] . ']' : '');
$courierName = Utils::sanitize($data['courier_name'] ?? '');

$newBatteryAmpereInput = Utils::sanitize($battery['new_battery_ampere'] ?? '');
$newBatteryAmpere = normalizeBatteryAmpereValue($newBatteryAmpereInput);
$newBatteryType = truncateStringValue(Utils::sanitize($battery['new_battery_type'] ?? ''), 100);
$batterySerialNumber = truncateStringValue(Utils::sanitize($battery['battery_serial_number'] ?? ''), 100);

$paymentCash = normalizeAmount($payment['payment_cash'] ?? 0);
$paymentCard = normalizeAmount($payment['payment_card'] ?? 0);
$paymentCheck = normalizeAmount($payment['payment_check'] ?? 0);
$vatAmount = normalizeAmount($invoice['vat'] ?? 0);

// Ø¯Ø±ÛŒØ§ÙØª Ù‚ÛŒÙ…Øª Ú©Ù„ Ùˆ Ù‚ÛŒÙ…Øª Ù¾Ø±Ø¯Ø§Ø®ØªÛŒ Ø§Ø² Ù¾ÛŒÚ© (Ø¨Ø±Ø§ÛŒ Ù†Ù…Ø§ÛŒØ´ Ø¯Ø± Ø§Ú©Ø³Ù„)
$finalTotalAmount = normalizeAmount($data['final_total_amount'] ?? $totalAmount); // Ù‚ÛŒÙ…Øª Ú©Ù„ Ø¨Ø¹Ø¯ Ø§Ø² ØªØ®ÙÛŒÙ Ùˆ Ø¨Ø§Ø·Ø±ÛŒ ÙØ±Ø³ÙˆØ¯Ù‡
$totalPaidAmount = normalizeAmount($data['total_paid_amount'] ?? ($paymentCash + $paymentCard + $paymentCheck)); // Ù‚ÛŒÙ…Øª Ù¾Ø±Ø¯Ø§Ø®ØªÛŒ

// Ù¾Ø±Ø¯Ø§Ø²Ø´ Ú†Ú©â€ŒÙ‡Ø§ Ø¨Ø§ Ø³Ø±ÛŒØ§Ù„ Ùˆ Ù…Ø¨Ù„Øº (Ø¨Ø±Ø§ÛŒ Ø³ÙØ§Ø±Ø´â€ŒÙ‡Ø§ÛŒ Ù¾ÛŒÚ©)
$checkData = [];
$checkCount = 0;
for ($i = 1; $i <= 5; $i++) {
    $checkAmount = normalizeAmount($data["check_{$i}_amount"] ?? 0);
    $checkSerial = Utils::sanitize($data["check_{$i}_serial_number"] ?? '');
    
    if ($checkAmount > 0 || !empty($checkSerial)) {
        $checkData["check_{$i}_amount"] = $checkAmount;
        $checkData["check_{$i}_serial_number"] = !empty($checkSerial) ? $checkSerial : null;
        $checkCount++;
    }
}

$products = [];
$customerItemRows = [];
$totalProductQuantity = 0;

$itemService = new CustomerItemService();
if (is_array($productsInput)) {
    foreach ($productsInput as $productItem) {
        if (!is_array($productItem)) {
            continue;
        }
        
        $quantity = max(1, (int)($productItem['quantity'] ?? 1));
        $unitPrice = normalizeAmount($productItem['price'] ?? 0);
        $discount = normalizeAmount($productItem['discount'] ?? 0);
        $tax = normalizeAmount($productItem['tax'] ?? 0);
        $totalPrice = normalizeAmount($productItem['total_price'] ?? ($unitPrice * $quantity - $discount));
        if ($totalPrice <= 0) {
            $totalPrice = max(0, ($unitPrice * $quantity) - $discount + $tax);
        }
        
        $title = Utils::sanitize($productItem['title'] ?? '');
        $productCode = Utils::sanitize($productItem['product_code'] ?? ($productItem['serial'] ?? ''));
        $serial = Utils::sanitize($productItem['serial'] ?? '');
        $warranty = !empty($productItem['warranty_date']) ? toStandardJalaliFormat(Utils::sanitize($productItem['warranty_date'])) : null;
        
        $products[] = [
            'title' => $title,
            'product_code' => $productCode,
            'serial' => $serial,
            'quantity' => $quantity,
            'price' => $unitPrice,
            'total_price' => $totalPrice,
            'discount' => $discount,
            'discount_percent' => isset($productItem['discount_percent']) ? (float)$productItem['discount_percent'] : 0,
            'tax' => $tax,
            'price_type' => Utils::sanitize($productItem['price_type'] ?? 'Public'),
            'warranty_date' => $warranty
        ];

        $customerItemRows[] = [
            'item_name' => $title ?: ($productCode ?: 'Ù…Ø­ØµÙˆÙ„ Ø«Ø¨Øª Ø´Ø¯Ù‡ Ø§Ø² Ù¾ÛŒÚ©'),
            'ampere' => null,
            'warranty_date' => $warranty,
            'serial_number' => $serial ?: $productCode ?: null,
            'price' => $unitPrice,
            'quantity' => $quantity
        ];

        $totalProductQuantity += $quantity;
    }
}

if ($totalProductQuantity === 0) {
    $fallbackName = $newBatteryType ?: 'Ù…Ø­ØµÙˆÙ„ Ø«Ø¨Øª Ø´Ø¯Ù‡ Ø§Ø² Ù¾ÛŒÚ©';
    $customerItemRows[] = [
        'item_name' => $fallbackName,
        'ampere' => $newBatteryAmpere,
        'warranty_date' => $warrantyDate,
        'serial_number' => !empty($batterySerialNumber) ? $batterySerialNumber : null,
        'price' => max(0, $totalAmount - $discountAmount),
        'quantity' => 1
    ];
    $totalProductQuantity = 1;
}

$productCountForStats = $totalProductQuantity;

$usedBatteriesInput = $data['used_batteries'] ?? [];
if (is_string($usedBatteriesInput)) {
    $decodedUsed = json_decode($usedBatteriesInput, true);
    if (is_array($decodedUsed)) {
        $usedBatteriesInput = $decodedUsed;
    } else {
        $usedBatteriesInput = [];
    }
}

$rawUsedBatteries = [];
if (is_array($usedBatteriesInput)) {
    foreach ($usedBatteriesInput as $usedEntry) {
        if (!is_array($usedEntry)) {
            continue;
        }
        $rawUsedBatteries[] = [
            'ampere' => Utils::sanitize($usedEntry['ampere'] ?? ''),
            'price' => normalizeAmount($usedEntry['price'] ?? 0),
            'rate_per_amp' => null,
        ];
    }
}

$normalizedUsedBatteries = $itemService->normalizeUsedBatteries($rawUsedBatteries);
$usedBatteryReceived = empty($normalizedUsedBatteries) ? 0 : 1;
$usedBatteryAmpere = $normalizedUsedBatteries[0]['ampere'] ?? null;
$usedBatteryType = null;

if (empty($normalizedUsedBatteries)) {
    $usedBatteryDesc = null;
} else {
    $usedBatteryLabels = array_map(function ($battery) {
        $amp = $battery['ampere'] ?? '';
        $price = (int)($battery['price'] ?? 0);
        if ($amp === '' && $price <= 0) {
            return null;
        }
        $label = $amp !== '' ? "{$amp} Ø¢Ù…Ù¾Ø±" : '';
        if ($price > 0) {
            $label .= ($label !== '' ? ' - ' : '') . number_format($price) . ' Ø±ÛŒØ§Ù„';
        }
        return $label;
    }, array_filter($normalizedUsedBatteries, function ($battery) {
        return !empty($battery['ampere']) || (int)($battery['price'] ?? 0) > 0;
    }));

    $usedBatteryLabels = array_filter($usedBatteryLabels);
    $usedBatteryDesc = empty($usedBatteryLabels) ? null : implode(' Ø› ', $usedBatteryLabels);
}

$totals = $itemService->calculateTotals($customerItemRows, $normalizedUsedBatteries);
$itemsTotal = $totals['items_total'];
$usedTotal = $totals['used_total'];
$totalAmount = $totals['payable_total'];

// Ø§Ú¯Ø± ØªØ®ÙÛŒÙ Ø¨Ù‡ ØµÙˆØ±Øª ØµØ±ÛŒØ­ Ø§Ø±Ø³Ø§Ù„ Ù†Ø´Ø¯Ù‡ØŒ Ø§Ø² ØªÙØ§ÙˆØª Ù…Ø¬Ù…ÙˆØ¹ Ø§Ù‚Ù„Ø§Ù… Ùˆ Ù…Ø¨Ù„Øº Ù†Ù‡Ø§ÛŒÛŒ Ù¾ÛŒÚ© Ù…Ø­Ø§Ø³Ø¨Ù‡ Ú©Ù†
if ($discountAmount <= 0 && $finalTotalAmount > 0 && $totalAmount > $finalTotalAmount) {
    $derivedDiscount = $totalAmount - $finalTotalAmount;
    if ($derivedDiscount > 0) {
        $discountAmount = $derivedDiscount;
    }
}

// Ø¨Ø±Ø±Ø³ÛŒ ÙØ±ÙˆØ´ Ù…Ø³ØªÙ‚ÛŒÙ… Ù…Ù†ÛŒØ¬Ø±
$referrerIdRaw = $data['referrer_id'] ?? '';
$isDirectSale = false;
$directSaleManagerId = null;
$referrerId = null;

if (!empty($referrerIdRaw)) {
    // Ø§Ú¯Ø± Ø¨Ø§ M_ Ø´Ø±ÙˆØ¹ Ø´ÙˆØ¯ = ÙØ±ÙˆØ´ Ù…Ø³ØªÙ‚ÛŒÙ… Ù…Ù†ÛŒØ¬Ø±
    if (strpos($referrerIdRaw, 'M_') === 0) {
        $isDirectSale = true;
        $directSaleManagerId = (int)str_replace('M_', '', $referrerIdRaw);
        $referrerId = null;
    } else {
        // Ø¨Ø±Ø±Ø³ÛŒ Ø§ÛŒÙ†Ú©Ù‡ Ø¢ÛŒØ§ referrerIdRaw ÛŒÚ© Ø´Ù…Ø§Ø±Ù‡ ØªÙ…Ø§Ø³ Ø§Ø³Øª (Ø´Ø±ÙˆØ¹ Ø¨Ø§ 09)
        if (preg_match('/^09\d{9}$/', $referrerIdRaw)) {
            // Ø´Ù…Ø§Ø±Ù‡ ØªÙ…Ø§Ø³ Ø§Ø³Øª - Ø¨Ø§ÛŒØ¯ Ø¨Ù‡ ID ØªØ¨Ø¯ÛŒÙ„ Ø´ÙˆØ¯
            Utils::logSystem("Create Invoice API: referrer_id is a phone number ({$referrerIdRaw}), searching for referrer...", 'info');
            $db->query("SELECT id FROM referrers WHERE phone = :phone LIMIT 1", ['phone' => $referrerIdRaw]);
            $referrerData = $db->getOne();
            if ($referrerData && isset($referrerData['id'])) {
                $referrerId = (int)$referrerData['id'];
                Utils::logSystem("Create Invoice API: Found referrer ID {$referrerId} for phone {$referrerIdRaw}", 'info');
            } else {
                Utils::logSystem("Create Invoice API: Referrer not found for phone {$referrerIdRaw}, proceeding without referrer", 'warning');
                $referrerId = null;
            }
        } elseif (preg_match('/^\d+$/', $referrerIdRaw)) {
            // Ø¹Ø¯Ø¯ Ø§Ø³Øª - Ù…Ø³ØªÙ‚ÛŒÙ…Ø§Ù‹ Ø§Ø³ØªÙØ§Ø¯Ù‡ Ú©Ù†
            $referrerId = (int)$referrerIdRaw;
            // Ø¨Ø±Ø±Ø³ÛŒ Ù…Ø­Ø¯ÙˆØ¯Ù‡ Ù…Ø¹ØªØ¨Ø±
            if ($referrerId > 2147483647 || $referrerId < 0) {
                Utils::logSystem("Create Invoice API: Invalid referrer_id value ({$referrerIdRaw}), setting to null", 'warning');
                $referrerId = null;
            }
        } else {
            // ØªÙ„Ø§Ø´ Ø¨Ø±Ø§ÛŒ ØªÙØ³ÛŒØ± Ù…Ù‚Ø¯Ø§Ø± Ø¨Ù‡ Ø¹Ù†ÙˆØ§Ù† Ú©Ø¯ Ù…Ø¹Ø±Ù
            $referralCode = Utils::sanitize($referrerIdRaw);
            if ($referralCode !== '') {
                Utils::logSystem("Create Invoice API: Treating referrer_id '{$referralCode}' as referral_code", 'info');
                $db->query("SELECT id FROM referrers WHERE referral_code = :code LIMIT 1", ['code' => $referralCode]);
                $referrerData = $db->getOne();
                if ($referrerData && isset($referrerData['id'])) {
                    $referrerId = (int)$referrerData['id'];
                    Utils::logSystem("Create Invoice API: Found referrer ID {$referrerId} for referral_code {$referralCode}", 'info');
                } else {
                    // Ø¨Ø±Ø±Ø³ÛŒ ÙØ±ÙˆØ´ Ù…Ø³ØªÙ‚ÛŒÙ… Ø¨Ø§ Ú©Ø¯ Ù…Ù†ÛŒØ¬Ø±
                    $db->query("SELECT id FROM users WHERE role = 'manager' AND referral_code = :code LIMIT 1", ['code' => $referralCode]);
                    $manager = $db->getOne();
                    if ($manager && isset($manager['id'])) {
                        $isDirectSale = true;
                        $directSaleManagerId = (int)$manager['id'];
                        $referrerId = null;
                        Utils::logSystem("Create Invoice API: Referral code {$referralCode} belongs to manager ID {$directSaleManagerId} (direct sale)", 'info');
                    } else {
                        Utils::logSystem("Create Invoice API: No referrer/manager found for referral_code {$referralCode}, proceeding without referrer", 'warning');
                    }
                }
            }
        }
    }
}

// Ø§Ø¹ØªØ¨Ø§Ø±Ø³Ù†Ø¬ÛŒ
$errors = [];

if (empty($name)) {
    $errors[] = 'Ù†Ø§Ù… Ù…Ø´ØªØ±ÛŒ Ø§Ù„Ø²Ø§Ù…ÛŒ Ø§Ø³Øª';
}

if (empty($phone)) {
    $errors[] = 'Ø´Ù…Ø§Ø±Ù‡ ØªÙ…Ø§Ø³ Ø§Ù„Ø²Ø§Ù…ÛŒ Ø§Ø³Øª';
} elseif (!Utils::validatePhone($phone)) {
    $errors[] = 'Ø´Ù…Ø§Ø±Ù‡ ØªÙ…Ø§Ø³ Ù†Ø§Ù…Ø¹ØªØ¨Ø± Ø§Ø³Øª';
}

if (empty($newBatteryAmpere)) {
    $errors[] = 'Ø¢Ù…Ù¾Ø± Ø¨Ø§Ø·Ø±ÛŒ Ù†Ùˆ Ø§Ù„Ø²Ø§Ù…ÛŒ Ø§Ø³Øª';
}

if (empty($newBatteryType)) {
    $errors[] = 'Ù†ÙˆØ¹ Ø¨Ø§Ø·Ø±ÛŒ Ù†Ùˆ Ø§Ù„Ø²Ø§Ù…ÛŒ Ø§Ø³Øª';
}

// Allow zero-amount invoices (for warranty/service cases) but block negatives
if ($totalAmount < 0) {
    $errors[] = 'Ù…Ø¨Ù„Øº ÙØ§Ú©ØªÙˆØ± Ù†Ù…ÛŒâ€ŒØªÙˆØ§Ù†Ø¯ Ù…Ù†ÙÛŒ Ø¨Ø§Ø´Ø¯';
}

if (!empty($errors)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Ø®Ø·Ø§ Ø¯Ø± Ø§Ø¹ØªØ¨Ø§Ø±Ø³Ù†Ø¬ÛŒ Ø¯Ø§Ø¯Ù‡â€ŒÙ‡Ø§',
        'errors' => $errors
    ]);
    exit;
}

try {
    $db = Database::getInstance();
    $db->beginTransaction();
    
    // ØªÙˆÙ„ÛŒØ¯ Ø´Ù…Ø§Ø±Ù‡ ÙØ§Ú©ØªÙˆØ±
    $db->query("SELECT MAX(CAST(invoice_number AS UNSIGNED)) as last_num FROM customers WHERE invoice_number REGEXP '^[0-9]+$'");
    $result = $db->getOne();
    $lastInvoiceNum = ($result && isset($result['last_num'])) ? (int)$result['last_num'] : 0;
    $nextNum = $lastInvoiceNum + 1;
    $invoiceNumber = str_pad($nextNum, 2, '0', STR_PAD_LEFT);
    
    // Ù…Ø­Ø§Ø³Ø¨Ù‡ Ù…Ø¨Ù„Øº Ù†Ù‡Ø§ÛŒÛŒ Ùˆ Ù¾Ø±Ø¯Ø§Ø®Øª Ù†Ø³ÛŒÙ‡
    $finalAmount = $totalAmount - $discountAmount;
    $totalPaid = $paymentCash + $paymentCard + $paymentCheck;
    $paymentCredit = max(0, $finalAmount - $totalPaid);
    
    // Ø¯Ø±ÛŒØ§ÙØª Ø§Ø·Ù„Ø§Ø¹Ø§Øª Ù…Ø¹Ø±Ù (Ø¯Ø± ØµÙˆØ±Øª ÙˆØ¬ÙˆØ¯)
    $referrerName = null;
    if ($referrerId) {
        $db->query("SELECT name FROM referrers WHERE id = :id", ['id' => $referrerId]);
        $refData = $db->getOne();
        $referrerName = $refData ? $refData['name'] : null;
    } elseif ($isDirectSale && $directSaleManagerId) {
        $db->query("SELECT name FROM users WHERE id = :id AND role = 'manager'", ['id' => $directSaleManagerId]);
        $mgrData = $db->getOne();
        $referrerName = $mgrData ? $mgrData['name'] . ' (ÙØ±ÙˆØ´ Ù…Ø³ØªÙ‚ÛŒÙ…)' : null;
    }
    
    // Ø¢Ù…Ø§Ø¯Ù‡â€ŒØ³Ø§Ø²ÛŒ Ù¾Ø§Ø±Ø§Ù…ØªØ±Ù‡Ø§ÛŒ Ú†Ú©â€ŒÙ‡Ø§
    $checkParams = [];
    $checkColumns = '';
    $checkValues = '';
    for ($i = 1; $i <= 5; $i++) {
        $checkAmount = $checkData["check_{$i}_amount"] ?? 0;
        $checkSerial = $checkData["check_{$i}_serial_number"] ?? null;
        
        if ($i > 1) {
            $checkColumns .= ', ';
            $checkValues .= ', ';
        }
        $checkColumns .= "check_{$i}_amount, check_{$i}_serial_number";
        $checkValues .= ":check_{$i}_amount, :check_{$i}_serial_number";
        $checkParams["check_{$i}_amount"] = $checkAmount;
        $checkParams["check_{$i}_serial_number"] = !empty($checkSerial) ? $checkSerial : null;
    }
    
    // Ø¨Ø±Ø±Ø³ÛŒ ÙˆØ¬ÙˆØ¯ Ø³ØªÙˆÙ†â€ŒÙ‡Ø§ÛŒ final_total_amount Ùˆ total_paid_amount Ø¯Ø± Ø¯ÛŒØªØ§Ø¨ÛŒØ³
    $db->query("SHOW COLUMNS FROM customers LIKE 'final_total_amount'");
    $hasFinalTotal = $db->getOne() !== false;
    
    $db->query("SHOW COLUMNS FROM customers LIKE 'total_paid_amount'");
    $hasTotalPaid = $db->getOne() !== false;
    
    // Ø³Ø§Ø®Øª Ø³ØªÙˆÙ†â€ŒÙ‡Ø§ÛŒ Ø§Ø¶Ø§ÙÛŒ (Ø§Ú¯Ø± ÙˆØ¬ÙˆØ¯ Ø¯Ø§Ø´ØªÙ‡ Ø¨Ø§Ø´Ù†Ø¯)
    $extraColumns = '';
    $extraValues = '';
    $extraParams = [];
    
    if ($hasFinalTotal) {
        $extraColumns .= ', final_total_amount';
        $extraValues .= ', :finalTotalAmount';
        $extraParams['finalTotalAmount'] = $finalTotalAmount;
    }
    
    if ($hasTotalPaid) {
        $extraColumns .= ', total_paid_amount';
        $extraValues .= ', :totalPaidAmount';
        $extraParams['totalPaidAmount'] = $totalPaidAmount;
    }
    
    // ØªØ¹ÛŒÛŒÙ† operator_id (Ú©Ø§Ø±Ø¨Ø± Ø«Ø¨Øªâ€ŒÚ©Ù†Ù†Ø¯Ù‡ ÙØ§Ú©ØªÙˆØ±)
    $operatorId = null;
    if ($isDirectSale && $directSaleManagerId) {
        // ÙØ±ÙˆØ´ Ù…Ø³ØªÙ‚ÛŒÙ… Ù…Ù†ÛŒØ¬Ø±
        $operatorId = $directSaleManagerId;
    } elseif ($referrerId) {
        // ÙØ±ÙˆØ´ Ø§Ø² Ø·Ø±ÛŒÙ‚ Ù…Ø¹Ø±Ù - Ù…Ù†ÛŒØ¬Ø± Ù…Ø¹Ø±Ù Ø±Ø§ operator Ø¯Ø± Ù†Ø¸Ø± Ù…ÛŒâ€ŒÚ¯ÛŒØ±ÛŒÙ…
        $db->query("SELECT manager_id FROM referrers WHERE id = :id", ['id' => $referrerId]);
        $referrerData = $db->getOne();
        if ($referrerData && isset($referrerData['manager_id'])) {
            $operatorId = $referrerData['manager_id'];
        }
    }
    
    // Ø«Ø¨Øª ÙØ§Ú©ØªÙˆØ±
    $db->query("
        INSERT INTO customers (
            name, phone, national_id, address, car_type, purchase_date, warranty_date, 
            referrer_id, operator_id, referrer_name, invoice_number, 
            new_battery_ampere, new_battery_type, battery_serial_number, 
            used_battery_ampere, used_battery_type, used_battery_desc, used_battery_received, 
            total_amount, discount_amount, payment_cash, payment_card, payment_check, 
            payment_credit, notes, courier_name, created_at" . 
            (!empty($checkColumns) ? ", {$checkColumns}" : "") . 
            $extraColumns . "
        ) VALUES (
            :name, :phone, :nationalId, :address, :carType, :purchaseDate, :warrantyDate,
            :referrerId, :operatorId, :referrerName, :invoiceNumber,
            :newBatteryAmpere, :newBatteryType, :batterySerialNumber,
            :usedBatteryAmpere, :usedBatteryType, :usedBatteryDesc, :usedBatteryReceived,
            :totalAmount, :discountAmount, :paymentCash, :paymentCard, :paymentCheck,
            :paymentCredit, :notes, :courierName, NOW()" . 
            (!empty($checkValues) ? ", {$checkValues}" : "") . 
            $extraValues . "
        )
    ", array_merge([
        'name' => $name,
        'phone' => $phone,
        'nationalId' => !empty($nationalId) ? $nationalId : null,
        'address' => !empty($address) ? $address : null,
        'carType' => !empty($vehicleCode) ? $vehicleCode : null,
        'purchaseDate' => $purchaseDate,
        'warrantyDate' => $warrantyDate,
        'referrerId' => $referrerId,
        'operatorId' => $operatorId,
        'referrerName' => $referrerName,
        'invoiceNumber' => $invoiceNumber,
        'newBatteryAmpere' => $newBatteryAmpere,
        'newBatteryType' => $newBatteryType,
        'batterySerialNumber' => !empty($batterySerialNumber) ? $batterySerialNumber : null,
        'usedBatteryAmpere' => $usedBatteryAmpere,
        'usedBatteryType' => $usedBatteryType,
        'usedBatteryDesc' => $usedBatteryDesc,
        'usedBatteryReceived' => $usedBatteryReceived,
        'totalAmount' => $totalAmount,
        'discountAmount' => $discountAmount,
        'paymentCash' => $paymentCash,
        'paymentCard' => $paymentCard,
        'paymentCheck' => $paymentCheck,
        'paymentCredit' => $paymentCredit,
        'notes' => $notes,
        'courierName' => !empty($courierName) ? $courierName : null
    ], $checkParams, $extraParams));
    
    $customerId = $db->lastInsertId();
    
    // Ù„Ø§Ú¯ Ø«Ø¨Øª Ù…Ø´ØªØ±ÛŒ
    Utils::logSystem("Ù…Ø´ØªØ±ÛŒ Ø¯Ø± battery-1804 Ø«Ø¨Øª Ø´Ø¯: Ù†Ø§Ù…={$name}, Ø´Ù…Ø§Ø±Ù‡ ØªÙ…Ø§Ø³={$phone}, ID={$customerId}, Ø´Ù…Ø§Ø±Ù‡ ÙØ§Ú©ØªÙˆØ±={$invoiceNumber}", 'info');

    try {
        $itemService->saveItems($customerId, $customerItemRows);
        $itemService->saveUsedBatteries($customerId, $normalizedUsedBatteries, true);
        Utils::logSystem("Ù…Ø­ØµÙˆÙ„Ø§Øª Ùˆ Ø¨Ø§Ø·Ø±ÛŒâ€ŒÙ‡Ø§ÛŒ ÙØ±Ø³ÙˆØ¯Ù‡ Ø¨Ø±Ø§ÛŒ Ù…Ø´ØªØ±ÛŒ ID={$customerId} Ø«Ø¨Øª Ø´Ø¯Ù†Ø¯", 'info');
    } catch (Throwable $itemSyncError) {
        Utils::logSystem('Customer items/used batteries sync failed (Peik invoice): ' . $itemSyncError->getMessage(), 'warning');
    }

    try {
        $accountingService = new AccountingInvoiceService();
        $accountingService->syncFromCustomer($customerId, 'P');
    } catch (Throwable $syncError) {
        Utils::logSystem('Accounting sync failed: ' . $syncError->getMessage(), 'warning');
    }
    
    // Ø¨Ù‡â€ŒØ±ÙˆØ²Ø±Ø³Ø§Ù†ÛŒ ØªØ¹Ø¯Ø§Ø¯ Ù…Ø¹Ø±ÙÛŒâ€ŒÙ‡Ø§ÛŒ Ù…Ø¹Ø±Ù (Ø§Ú¯Ø± Ù…Ø¹Ø±Ù ÙˆØ¬ÙˆØ¯ Ø¯Ø§Ø±Ø¯)
    if ($referrerId) {
        $db->query("
            UPDATE referrers 
            SET total_referrals = total_referrals + :referralCount 
            WHERE id = :referrerId
        ", [
            'referralCount' => $productCountForStats,
            'referrerId' => $referrerId
        ]);
    }
    
    // Ù‡Ù…ÛŒØ´Ù‡ pending_sales_count Ø±Ø§ Ø¨Ù‡â€ŒØ±ÙˆØ²Ø±Ø³Ø§Ù†ÛŒ Ú©Ù† (Ø­ØªÛŒ Ø§Ú¯Ø± Ú©Ù…ÛŒØ³ÛŒÙˆÙ† ØºÛŒØ±ÙØ¹Ø§Ù„ Ø¨Ø§Ø´Ø¯)
    // $productCountForStats Ù‚Ø¨Ù„Ø§Ù‹ Ù…Ø­Ø§Ø³Ø¨Ù‡ Ø´Ø¯Ù‡ Ùˆ ØªØ¹Ø¯Ø§Ø¯ Ú©Ù„ Ø¨Ø§Ø·Ø±ÛŒâ€ŒÙ‡Ø§ Ø§Ø³Øª
    if ($isDirectSale && $directSaleManagerId) {
        // ÙØ±ÙˆØ´ Ù…Ø³ØªÙ‚ÛŒÙ… Ù…Ù†ÛŒØ¬Ø±
        incrementPendingSalesCount($db, $directSaleManagerId, $productCountForStats);
    } elseif ($referrerId) {
        // ÙØ±ÙˆØ´ Ø¨Ø§ Ù…Ø¹Ø±Ù
        incrementPendingSalesCount($db, $referrerId, $productCountForStats);
        
        // Ø¨Ø±Ø±Ø³ÛŒ Ø§ÛŒÙ†Ú©Ù‡ Ø¢ÛŒØ§ Ù…Ø¹Ø±Ù Ù…Ù†ÛŒØ¬Ø± Ø¯Ø§Ø±Ø¯ ÛŒØ§ Ù†Ù‡
        $db->query("SELECT manager_id FROM referrers WHERE id = :id", ['id' => $referrerId]);
        $referrerData = $db->getOne();
        
        if ($referrerData && !empty($referrerData['manager_id'])) {
            $managerId = $referrerData['manager_id'];
            incrementPendingSalesCount($db, $managerId, $productCountForStats);
        }
    }
    
    // Ù¾Ø±Ø¯Ø§Ø²Ø´ Ú©Ù…ÛŒØ³ÛŒÙˆÙ† (Ø§Ú¯Ø± Ø³ÛŒØ³ØªÙ… Ú©Ù…ÛŒØ³ÛŒÙˆÙ† ÙØ¹Ø§Ù„ Ø¨Ø§Ø´Ø¯)
    try {
        // Ø¨Ø±Ø±Ø³ÛŒ ÙˆØ¬ÙˆØ¯ CommissionService
        $commissionServicePath = dirname(__DIR__) . '/Manager/services/CommissionService.php';
        if (file_exists($commissionServicePath)) {
            require_once $commissionServicePath;
            
            $db->query("SELECT setting_value FROM commission_settings WHERE setting_key = 'system_active'");
            $activeSetting = $db->getOne();
            $isActive = $activeSetting && $activeSetting['setting_value'] == '1';
            
            if ($isActive && class_exists('CommissionService')) {
                $commissionService = new CommissionService($db);
                
                if ($isDirectSale && $directSaleManagerId) {
                    // ÙØ±ÙˆØ´ Ù…Ø³ØªÙ‚ÛŒÙ… Ù…Ù†ÛŒØ¬Ø±
                    
                    $referrerCommission = $commissionService->calculateCommission($finalAmount, 'referrer');
                    
                    $db->query("
                        INSERT INTO commissions (
                            customer_id, referrer_id, manager_id, sale_amount,
                            referrer_commission, manager_commission,
                            referrer_status, manager_status
                        ) VALUES (
                            :customer_id, NULL, :manager_id, :sale_amount,
                            :referrer_commission, 0,
                            'pending', 'pending'
                        )
                    ", [
                        'customer_id' => $customerId,
                        'manager_id' => $directSaleManagerId,
                        'sale_amount' => $finalAmount,
                        'referrer_commission' => $referrerCommission
                    ]);
                    
                    incrementUserWallet($db, $directSaleManagerId, $referrerCommission, $productCountForStats);
                    
                } elseif ($referrerId) {
                    // ÙØ±ÙˆØ´ Ø¨Ø§ Ù…Ø¹Ø±Ù
                    $db->query("SELECT manager_id FROM referrers WHERE id = :id", ['id' => $referrerId]);
                    $referrerData = $db->getOne();
                    
                    if ($referrerData && !empty($referrerData['manager_id'])) {
                        $managerId = $referrerData['manager_id'];
                        
                        $referrerCommission = $commissionService->calculateCommission($finalAmount, 'referrer');
                        $managerCommission = $commissionService->calculateCommission($finalAmount, 'manager');
                        
                        $db->query("
                            INSERT INTO commissions (
                                customer_id, referrer_id, manager_id, sale_amount,
                                referrer_commission, manager_commission,
                                referrer_status, manager_status
                            ) VALUES (
                                :customer_id, :referrer_id, :manager_id, :sale_amount,
                                :referrer_commission, :manager_commission,
                                'pending', 'pending'
                            )
                        ", [
                            'customer_id' => $customerId,
                            'referrer_id' => $referrerId,
                            'manager_id' => $managerId,
                            'sale_amount' => $finalAmount,
                            'referrer_commission' => $referrerCommission,
                            'manager_commission' => $managerCommission
                        ]);
                        
                        incrementUserWallet($db, $referrerId, $referrerCommission, $productCountForStats);
                        incrementUserWallet($db, $managerId, $managerCommission, $productCountForStats);
                    } else {
                        // Ù…Ø¹Ø±Ù Ù…Ù†ÛŒØ¬Ø± Ù†Ø¯Ø§Ø±Ø¯ØŒ ÙÙ‚Ø· Ú©Ù…ÛŒØ³ÛŒÙˆÙ† Ù…Ø¹Ø±Ù Ø±Ø§ Ø«Ø¨Øª Ú©Ù†
                        $referrerCommission = $commissionService->calculateCommission($finalAmount, 'referrer');
                        
                        $db->query("
                            INSERT INTO commissions (
                                customer_id, referrer_id, manager_id, sale_amount,
                                referrer_commission, manager_commission,
                                referrer_status, manager_status
                            ) VALUES (
                                :customer_id, :referrer_id, NULL, :sale_amount,
                                :referrer_commission, 0,
                                'pending', 'pending'
                            )
                        ", [
                            'customer_id' => $customerId,
                            'referrer_id' => $referrerId,
                            'sale_amount' => $finalAmount,
                            'referrer_commission' => $referrerCommission
                        ]);
                        
                        incrementUserWallet($db, $referrerId, $referrerCommission, $productCountForStats);
                    }
                }
            }
        }
    } catch (Exception $e) {
        // Ù„Ø§Ú¯ Ø®Ø·Ø§ Ø§Ù…Ø§ Ø§Ø¯Ø§Ù…Ù‡ Ø¨Ø¯Ù‡
        Utils::logSystem("Ø®Ø·Ø§ Ø¯Ø± Ù¾Ø±Ø¯Ø§Ø²Ø´ Ú©Ù…ÛŒØ³ÛŒÙˆÙ† (API): " . $e->getMessage(), 'commission_error');
    }
    
    $db->commit();
    
    // Ù„Ø§Ú¯ Ù…ÙˆÙÙ‚ÛŒØªâ€ŒØ¢Ù…ÛŒØ² Ø«Ø¨Øª
    Utils::logSystem("ÙØ§Ú©ØªÙˆØ± Ø§Ø² Ù¾ÛŒÚ© Ø¨Ø§ Ù…ÙˆÙÙ‚ÛŒØª Ø«Ø¨Øª Ø´Ø¯: Ù…Ø´ØªØ±ÛŒ ID={$customerId}, Ø´Ù…Ø§Ø±Ù‡ ÙØ§Ú©ØªÙˆØ±={$invoiceNumber}, Ù…Ø´ØªØ±ÛŒ={$name} ({$phone})", 'info');
    
    // Ø§Ø±Ø³Ø§Ù„ Ù¾Ø§Ø³Ø® Ù…ÙˆÙÙ‚
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'ÙØ§Ú©ØªÙˆØ± Ø¨Ø§ Ù…ÙˆÙÙ‚ÛŒØª Ø«Ø¨Øª Ø´Ø¯',
        'invoice_id' => $customerId,
        'invoice_number' => $invoiceNumber,
        'customer_id' => $customerId,
        'customer_name' => $name,
        'customer_phone' => $phone,
        'source' => 'battery_1804',
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    
} catch (PDOException $e) {
    if (databaseIsInTransaction($db)) {
        rollbackSafely($db);
    }
    
    Utils::logSystem("Create Invoice API Database Error: " . $e->getMessage(), 'error');
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ø®Ø·Ø§ Ø¯Ø± Ø¯Ø³ØªØ±Ø³ÛŒ Ø¨Ù‡ Ø¯ÛŒØªØ§Ø¨ÛŒØ³',
        'error' => 'Database error'
    ]);
    
} catch (Exception $e) {
    if (databaseIsInTransaction($db)) {
        rollbackSafely($db);
    }
    
    Utils::logSystem("Create Invoice API Error: " . $e->getMessage(), 'error');
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Ø®Ø·Ø§ÛŒ Ø³Ø±ÙˆØ±',
        'error' => 'Internal server error'
    ]);
}



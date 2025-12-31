<?php
/**
 * دریافت جزئیات تسویه حساب کاربر
 */
// جلوگیری از نمایش خطاهای PHP
error_reporting(0);
ini_set('display_errors', 0);

require_once(__DIR__ . '/../../../config.php');

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'دسترسی غیرمجاز']);
    exit;
}

$userId = $_GET['user_id'] ?? null;
if (!$userId) {
    http_response_code(400);
    echo json_encode(['error' => 'شناسه کاربر الزامی است']);
    exit;
}

try {
    $db = Database::getInstance();
    
    // دریافت اطلاعات کاربر و محاسبه کمیسیون واقعی
    $userQuery = "
        (
            SELECT 
                u.id,
                u.name,
                u.phone,
                u.role,
                (SELECT COALESCE(SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * 2.0 / 100), 0) FROM customers c 
                 INNER JOIN referrers r ON c.referrer_id = r.id 
                 WHERE r.manager_id = u.id) as commission_amount,
                (SELECT COALESCE(SUM(c.total_amount - COALESCE(c.discount_amount, 0)), 0) FROM customers c 
                 INNER JOIN referrers r ON c.referrer_id = r.id 
                 WHERE r.manager_id = u.id) as total_sales,
                (SELECT COUNT(*) FROM referrers r WHERE r.manager_id = u.id) as sales_count,
                (SELECT MAX(s.settled_at) FROM settlements s WHERE s.user_id = u.id) as last_settlement_at
            FROM users u
            WHERE u.id = ? AND u.role = 'manager'
        )
        UNION ALL
        (
            SELECT 
                r.id,
                r.name,
                r.phone,
                'introducer' as role,
                (SELECT COALESCE(SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * 3.0 / 100), 0) FROM customers c 
                 WHERE c.referrer_id = r.id) as commission_amount,
                (SELECT COALESCE(SUM(c.total_amount - COALESCE(c.discount_amount, 0)), 0) FROM customers c 
                 WHERE c.referrer_id = r.id) as total_sales,
                (SELECT COUNT(*) FROM customers c WHERE c.referrer_id = r.id) as sales_count,
                (SELECT MAX(s.settled_at) FROM settlements s WHERE s.user_id = r.id) as last_settlement_at
            FROM referrers r
            WHERE r.id = ?
        )
    ";
    
    $user = $db->query($userQuery, [$userId, $userId])->getOne();
    
    if (!$user) {
        http_response_code(404);
        echo json_encode(['error' => 'کاربر یافت نشد']);
        exit;
    }
    
    $db->query("SELECT balance, pending_sales_count, lifetime_sales_count, last_settlement_at FROM user_wallets WHERE user_id = :user_id", ['user_id' => $userId]);
    $wallet = $db->getOne() ?: [
        'balance' => 0,
        'pending_sales_count' => 0,
        'lifetime_sales_count' => 0,
        'last_settlement_at' => null
    ];
    
    // دریافت اطلاعات بر اساس نقش کاربر
    if ($user['role'] === 'manager') {
        // دریافت معرف‌های منیجر
        $referrersQuery = "
            SELECT 
                r.id,
                r.name,
                r.phone,
                COUNT(c.id) as invoices_count,
                COALESCE(SUM(c.total_amount), 0) as total_sales,
                COALESCE(SUM(c.total_amount * 5 / 100), 0) as commission
            FROM referrers r
            LEFT JOIN customers c ON r.id = c.referrer_id
            WHERE r.manager_id = ?
            GROUP BY r.id, r.name, r.phone
            ORDER BY total_sales DESC
        ";
        
        $referrers = $db->query($referrersQuery, [$userId])->getAll();
        
        // دریافت فاکتورهای اخیر منیجر
        $invoicesQuery = "
            SELECT 
                c.id,
                c.id as invoice_number,
                c.total_amount,
                c.created_at,
                c.name as customer_name,
                c.phone as customer_phone,
                r.name as referrer_name
            FROM customers c
            LEFT JOIN referrers r ON c.referrer_id = r.id
            WHERE r.manager_id = ?
            ORDER BY c.created_at DESC
            LIMIT 20
        ";
        
        $invoices = $db->query($invoicesQuery, [$userId])->getAll();
    } else {
        // اگر معرف باشد، فقط فاکتورهای خودش
        $referrers = [];
        
        $invoicesQuery = "
            SELECT 
                c.id,
                c.id as invoice_number,
                c.total_amount,
                c.created_at,
                c.name as customer_name,
                c.phone as customer_phone,
                r.name as referrer_name
            FROM customers c
            LEFT JOIN referrers r ON c.referrer_id = r.id
            WHERE c.referrer_id = ?
            ORDER BY c.created_at DESC
            LIMIT 20
        ";
        
        $invoices = $db->query($invoicesQuery, [$userId])->getAll();
    }
    
    // محاسبه آمار کلی
    $totalReferrers = count($referrers);
    $totalInvoices = array_sum(array_column($referrers, 'invoices_count'));
    $totalSales = array_sum(array_column($referrers, 'total_sales'));
    $totalCommission = array_sum(array_column($referrers, 'commission'));
    
    $pendingSales = (int)($wallet['pending_sales_count'] ?? 0);
    $balance = (float)($wallet['balance'] ?? $user['commission_amount']);
    $defaultChunkSize = defined('SETTLEMENT_DEFAULT_CHUNK') ? max(1, (int)SETTLEMENT_DEFAULT_CHUNK) : (defined('SETTLEMENT_COUNT_STEP') ? max(1, (int)SETTLEMENT_COUNT_STEP) : 5);
    $defaultSettle = $pendingSales >= $defaultChunkSize ? (int)floor($pendingSales / $defaultChunkSize) * $defaultChunkSize : $pendingSales;
    if ($defaultSettle === 0 && $pendingSales > 0) {
        $defaultSettle = $pendingSales;
    }
    
    // آماده‌سازی داده‌ها برای نمایش
    $userData = array_merge($user, [
        'balance' => $balance,
        'pending_sales_count' => $pendingSales,
        'lifetime_sales_count' => (int)($wallet['lifetime_sales_count'] ?? 0),
        'default_settle_count' => $defaultSettle,
        'average_sale_amount' => $pendingSales > 0 ? (int)floor($balance / $pendingSales) : 0,
        'referrers_count' => count($referrers),
        'recent_sales' => array_slice($invoices, 0, 10),
        'last_settlement_at' => $wallet['last_settlement_at']
    ]);
    
    echo json_encode([
        'success' => true,
        'data' => $userData
    ]);
    
} catch (Exception $e) {
    error_log("User settlement details error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'خطا در دریافت جزئیات']);
}
?>

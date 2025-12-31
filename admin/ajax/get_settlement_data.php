<?php
/**
 * دریافت اطلاعات تسویه حساب
 */
// جلوگیری از نمایش خطاهای PHP
error_reporting(0);
ini_set('display_errors', 0);

require_once(__DIR__ . '/../../config.php');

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

try {
    $db = Database::getInstance();
    
    // بررسی وجود جداول
    $checkTables = $db->query("SHOW TABLES LIKE 'user_wallets'");
    if ($checkTables->rowCount() == 0) {
        // اگر جدول وجود ندارد، لیست خالی برگردان
        echo json_encode([
            'success' => true,
            'data' => [
                'users' => [],
                'stats' => [
                    'total_balance' => 0,
                    'total_users' => 0,
                    'total_commission' => 0
                ]
            ]
        ]);
        exit;
    }
    
    $countStep = defined('SETTLEMENT_COUNT_STEP') ? max(1, (int)SETTLEMENT_COUNT_STEP) : 5;
    
    // دریافت لیست کاربران با تمرکز بر تعداد فروش‌های در انتظار تسویه
    $query = "
        (
            SELECT 
                u.id,
                u.name,
                u.phone,
                u.role,
                COALESCE(uw.balance, 0) AS wallet_balance,
                COALESCE(uw.pending_sales_count, 0) AS pending_sales_count,
                COALESCE(uw.lifetime_sales_count, 0) AS lifetime_sales_count,
                uw.last_settlement_at,
                (SELECT COUNT(*) FROM referrers r WHERE r.manager_id = u.id) AS referrers_count,
                (SELECT COALESCE(SUM(c.total_amount - COALESCE(c.discount_amount, 0)), 0)
                    FROM customers c 
                    INNER JOIN referrers r ON c.referrer_id = r.id 
                    WHERE r.manager_id = u.id) AS total_sales,
                COALESCE(uw.balance, 0) AS commission_amount,
                (
                    SELECT MAX(c.created_at) FROM customers c 
                    INNER JOIN referrers r ON c.referrer_id = r.id 
                    WHERE r.manager_id = u.id
                ) AS last_sale_date
            FROM users u
            LEFT JOIN user_wallets uw ON uw.user_id = u.id
            WHERE u.role = 'manager'
              AND COALESCE(uw.pending_sales_count, 0) > 0
        )
        UNION ALL
        (
            SELECT 
                r.id,
                r.name,
                r.phone,
                'introducer' AS role,
                COALESCE(uw.balance, 0) AS wallet_balance,
                COALESCE(uw.pending_sales_count, 0) AS pending_sales_count,
                COALESCE(uw.lifetime_sales_count, 0) AS lifetime_sales_count,
                uw.last_settlement_at,
                0 AS referrers_count,
                (SELECT COALESCE(SUM(c.total_amount - COALESCE(c.discount_amount, 0)), 0)
                    FROM customers c 
                    WHERE c.referrer_id = r.id) AS total_sales,
                COALESCE(uw.balance, 0) AS commission_amount,
                (SELECT MAX(c.created_at) FROM customers c 
                 WHERE c.referrer_id = r.id) AS last_sale_date
            FROM referrers r
            LEFT JOIN user_wallets uw ON uw.user_id = r.id
            WHERE COALESCE(uw.pending_sales_count, 0) > 0
        )
        ORDER BY pending_sales_count DESC, wallet_balance DESC
    ";
    
    $users = $db->query($query)->getAll();
    
    // پردازش داده‌ها
    $totalBalance = 0;
    $totalPendingSales = 0;
    
    foreach ($users as &$user) {
        $pendingCount = (int)($user['pending_sales_count'] ?? 0);
        $balance = (float)($user['wallet_balance'] ?? 0);
        $user['balance'] = $balance;
        $user['commission_amount'] = $balance;
        $user['average_sale_amount'] = $pendingCount > 0 ? (int)floor($balance / $pendingCount) : 0;
        $chunkSize = defined('SETTLEMENT_DEFAULT_CHUNK') ? max(1, (int)SETTLEMENT_DEFAULT_CHUNK) : $countStep;
        $defaultChunk = $pendingCount >= $chunkSize ? (int)floor($pendingCount / $chunkSize) * $chunkSize : $pendingCount;
        if ($defaultChunk === 0 && $pendingCount > 0) {
            $defaultChunk = $pendingCount;
        }
        $user['default_settle_count'] = $defaultChunk;
        
        $totalBalance += $balance;
        $totalPendingSales += $pendingCount;
    }
    unset($user);
    
    // محاسبه آمار کلی
    $totalUsers = count($users);
    
    echo json_encode([
        'success' => true,
        'data' => [
            'users' => $users,
            'stats' => [
                'total_balance' => $totalBalance,
                'total_users' => $totalUsers,
                'total_pending_sales' => $totalPendingSales,
                'total_commission' => $totalBalance
            ]
        ]
    ]);
    
} catch (Exception $e) {
    error_log("Settlement data error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'خطا در دریافت اطلاعات: ' . $e->getMessage()]);
}
?>

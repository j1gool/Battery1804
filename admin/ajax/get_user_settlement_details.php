<?php
/**
 * دریافت جزئیات تسویه حساب کاربر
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
    
    // دریافت اطلاعات بر اساس نقش کاربر
    $db->query("SELECT balance, pending_sales_count, lifetime_sales_count, last_settlement_at FROM user_wallets WHERE user_id = :user_id", ['user_id' => $userId]);
    $wallet = $db->getOne() ?: [
        'balance' => 0,
        'pending_sales_count' => 0,
        'lifetime_sales_count' => 0,
        'last_settlement_at' => null
    ];
    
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
        
        // دریافت آخرین فاکتورها (تسویه نشده)
        $pendingCount = (int)($wallet['pending_sales_count'] ?? 0);
        
        // فروش‌های با واسطه معرف - آخرین 100 تا
        $referrerSalesQuery = "
            SELECT 
                c.id,
                c.invoice_number,
                c.total_amount,
                c.discount_amount,
                (c.total_amount - COALESCE(c.discount_amount, 0)) as final_amount,
                c.created_at,
                c.name as customer_name,
                c.phone as customer_phone,
                r.name as referrer_name_raw,
                r.phone as referrer_phone,
                'referrer' as sale_type
            FROM customers c
            INNER JOIN referrers r ON c.referrer_id = r.id
            WHERE r.manager_id = :manager_id 
            ORDER BY c.created_at DESC
            LIMIT 100
        ";
        
        $referrerSales = $db->query($referrerSalesQuery, ['manager_id' => $userId])->getAll();
        
        // فروش‌های مستقیم - فقط اگر operator_id ست شده باشد
        $directSalesQuery = "
            SELECT 
                c.id,
                c.invoice_number,
                c.total_amount,
                c.discount_amount,
                (c.total_amount - COALESCE(c.discount_amount, 0)) as final_amount,
                c.created_at,
                c.purchase_date,
                c.name as customer_name,
                c.phone as customer_phone,
                'direct' as sale_type
            FROM customers c
            WHERE c.operator_id = :manager_id
                AND c.referrer_id IS NULL
            ORDER BY c.created_at DESC
            LIMIT 100
        ";
        
        $directSales = $db->query($directSalesQuery, ['manager_id' => $userId])->getAll();
        
        // ترکیب
        $rawInvoices = array_merge($referrerSales, $directSales);
        
        // مرتب‌سازی و محدود کردن به pending_count
        usort($rawInvoices, function($a, $b) {
            return strtotime($b['created_at']) - strtotime($a['created_at']);
        });
        
        if ($pendingCount > 0) {
            $rawInvoices = array_slice($rawInvoices, 0, $pendingCount);
        }
        
        // جداسازی فروش‌های مستقیم و با واسطه معرف
        $referrerSalesList = [];
        $directSalesList = [];
        
        foreach ($rawInvoices as $invoice) {
            if ($invoice['sale_type'] === 'direct') {
                // فروش مستقیم توسط منیجر
                $invoice['referrer_name'] = '🔵 فروش مستقیم';
                $invoice['sale_label'] = 'مستقیم';
                $directSalesList[] = $invoice;
            } elseif ($invoice['sale_type'] === 'referrer' && !empty($invoice['referrer_name_raw'])) {
                // فروش از طریق معرف
                $referrerInfo = $invoice['referrer_name_raw'];
                if (!empty($invoice['referrer_phone'])) {
                    $referrerInfo .= ' (' . $invoice['referrer_phone'] . ')';
                }
                $invoice['referrer_name'] = '👤 معرف: ' . $referrerInfo;
                $invoice['sale_label'] = 'معرف';
                $referrerSalesList[] = $invoice;
            }
        }
        
        // ترکیب برای لیست کلی
        $invoices = array_merge($referrerSalesList, $directSalesList);
    } else {
        // اگر معرف باشد، فقط فاکتورهای تسویه نشده خودش
        $referrers = [];
        
        // دریافت تعداد فروش‌های تسویه نشده
        $pendingCount = (int)($wallet['pending_sales_count'] ?? 0);
        
        if ($pendingCount > 0) {
            // آخرین N فاکتور معرف
            $invoicesQuery = "
                SELECT 
                    c.id,
                    c.invoice_number,
                    c.total_amount,
                    c.discount_amount,
                    (c.total_amount - COALESCE(c.discount_amount, 0)) as final_amount,
                    c.created_at,
                    c.name as customer_name,
                    c.phone as customer_phone,
                    r.name as referrer_name
                FROM customers c
                LEFT JOIN referrers r ON c.referrer_id = r.id
                WHERE c.referrer_id = :referrer_id
                ORDER BY c.created_at DESC
                LIMIT :pending_limit
            ";
            
            $rawInvoices = $db->query($invoicesQuery, [
                'referrer_id' => $userId,
                'pending_limit' => $pendingCount
            ])->getAll();
        } else {
            $rawInvoices = [];
        }
        
        $referrerSalesList = $rawInvoices;
        $directSalesList = [];
        $invoices = $rawInvoices;
    }
    
    // محاسبه آمار کلی
    $totalReferrers = count($referrers);
    $totalInvoices = array_sum(array_column($referrers, 'invoices_count'));
    $totalSales = array_sum(array_column($referrers, 'total_sales'));
    $totalCommission = array_sum(array_column($referrers, 'commission'));
    
    // تبدیل تاریخ آخرین تسویه به شمسی
    $lastSettlementJalali = null;
    if (!empty($wallet['last_settlement_at'])) {
        $lastSettlementJalali = JalaliDate::toJalali($wallet['last_settlement_at'], 'Y/m/d H:i:s');
    }
    
    // تبدیل تاریخ فروش‌ها به شمسی
    $formattedInvoices = [];
    foreach ($invoices as $invoice) {
        $invoice['created_at_jalali'] = JalaliDate::toJalali($invoice['created_at'], 'Y/m/d H:i:s');
        $formattedInvoices[] = $invoice;
    }
    
    // آماده‌سازی داده‌ها برای نمایش
    $pendingSales = (int)($wallet['pending_sales_count'] ?? 0);
    $balance = (float)($wallet['balance'] ?? $user['commission_amount']);
    $defaultChunkSize = defined('SETTLEMENT_DEFAULT_CHUNK') ? max(1, (int)SETTLEMENT_DEFAULT_CHUNK) : (defined('SETTLEMENT_COUNT_STEP') ? max(1, (int)SETTLEMENT_COUNT_STEP) : 5);
    $defaultSettle = $pendingSales >= $defaultChunkSize ? (int)floor($pendingSales / $defaultChunkSize) * $defaultChunkSize : $pendingSales;
    if ($defaultSettle === 0 && $pendingSales > 0) {
        $defaultSettle = $pendingSales;
    }
    
    $userData = array_merge($user, [
        'balance' => $balance,
        'pending_sales_count' => $pendingSales,
        'lifetime_sales_count' => (int)($wallet['lifetime_sales_count'] ?? 0),
        'default_settle_count' => $defaultSettle,
        'average_sale_amount' => $pendingSales > 0 ? (int)floor($balance / $pendingSales) : 0,
        'referrers_count' => count($referrers),
        'last_settlement_at' => $lastSettlementJalali, // تاریخ شمسی
    ]);
    
    // تبدیل تاریخ‌ها به شمسی برای فروش‌های مستقیم
    foreach ($directSalesList as &$sale) {
        if (!empty($sale['purchase_date']) && strpos($sale['purchase_date'], '/') !== false) {
            $sale['purchase_date_jalali'] = $sale['purchase_date'];
        } else {
            $sale['purchase_date_jalali'] = JalaliDate::toJalali($sale['created_at'], 'Y/m/d');
        }
        $sale['created_at_jalali'] = JalaliDate::toJalali($sale['created_at'], 'Y/m/d H:i:s');
    }
    unset($sale);
    
    echo json_encode([
        'success' => true,
        'data' => [
            'user' => $userData,
            'referrers' => $referrers,
            'recent_sales' => $formattedInvoices, // فاکتورهای تسویه نشده با تاریخ شمسی
            'referrer_sales' => array_map(function($sale) {
                $sale['created_at_jalali'] = JalaliDate::toJalali($sale['created_at'], 'Y/m/d H:i:s');
                return $sale;
            }, $referrerSalesList),
            'direct_sales' => $directSalesList,
            'stats' => [
                'total_referrers' => $totalReferrers,
                'total_invoices' => count($formattedInvoices),
                'total_sales' => $totalSales,
                'total_commission' => $totalCommission,
                'referrer_sales_count' => count($referrerSalesList),
                'direct_sales_count' => count($directSalesList)
            ]
        ]
    ]);
    
} catch (Exception $e) {
    error_log("User settlement details error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'خطا در دریافت جزئیات']);
}
?>

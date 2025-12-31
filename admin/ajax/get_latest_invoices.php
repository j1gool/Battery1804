<?php
/**
 * دریافت آخرین فاکتورها برای تب خریدهای اخیر
 */
require_once dirname(dirname(__DIR__)) . '/config.php';
require_once dirname(dirname(__DIR__)) . '/includes/jalali_date.php';

// شروع session برای بررسی دسترسی
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز'], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

// لاگ شروع درخواست
error_log("admin/get_latest_invoices.php: شروع درخواست - " . date('Y-m-d H:i:s'));

try {
    $db = Database::getInstance();
    error_log("admin/get_latest_invoices.php: اتصال به دیتابیس موفق");
    
    // دریافت آخرین 10 فاکتور دارای معرف
    $sql = "
        SELECT 
            c.id,
            c.name AS customer_name,
            c.phone AS customer_phone,
            r.name AS referrer,
            r.referral_code AS referrer_code,
            (c.total_amount - COALESCE(c.discount_amount, 0)) AS final_price,
            c.created_at
        FROM customers c
        LEFT JOIN referrers r ON r.id = c.referrer_id
        WHERE c.referrer_id IS NOT NULL
        ORDER BY c.created_at DESC 
        LIMIT 10
    ";
    
    error_log("admin/get_latest_invoices.php: اجرای کوئری: " . $sql);
    $db->query($sql);
    
    $invoices = $db->getAll();
    error_log("admin/get_latest_invoices.php: تعداد فاکتورهای دریافت شده: " . count($invoices));
    
    // تبدیل تاریخ‌ها به شمسی
    foreach ($invoices as &$invoice) {
        if (!empty($invoice['created_at'])) {
            $invoice['created_at_jalali'] = gregorianToJalaliDateOnly($invoice['created_at']);
        } else {
            $invoice['created_at_jalali'] = 'نامشخص';
        }
    }
    unset($invoice); // حذف reference
    
    error_log("admin/get_latest_invoices.php: تبدیل تاریخ‌ها انجام شد");
    
    $response = [
        'success' => true,
        'invoices' => $invoices,
        'count' => count($invoices)
    ];
    
    error_log("admin/get_latest_invoices.php: پاسخ ارسال شد - موفق");
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    error_log("admin/get_latest_invoices.php: خطا - " . $e->getMessage());
    error_log("admin/get_latest_invoices.php: Stack trace - " . $e->getTraceAsString());
    
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'debug' => [
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]
    ], JSON_UNESCAPED_UNICODE);
}
?>
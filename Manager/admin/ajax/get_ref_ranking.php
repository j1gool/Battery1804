<?php
/**
 * دریافت رتبه‌بندی معرف‌ها بر اساس فروش
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';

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
error_log("get_ref_ranking.php: شروع درخواست - " . date('Y-m-d H:i:s'));

try {
    $db = Database::getInstance();
    error_log("get_ref_ranking.php: اتصال به دیتابیس موفق");
    
    // دریافت درصد کمیسیون معرف از تنظیمات
    $sql1 = "
        SELECT setting_value 
        FROM commission_settings 
        WHERE setting_key = 'referrer_percentage' 
        LIMIT 1
    ";
    
    error_log("get_ref_ranking.php: اجرای کوئری تنظیمات: " . $sql1);
    $db->query($sql1);
    $referrerRate = $db->getOne();
    $referrerPercentage = !empty($referrerRate) ? floatval($referrerRate['setting_value']) : 5; // پیش‌فرض 5%
    
    error_log("get_ref_ranking.php: درصد کمیسیون معرف: " . $referrerPercentage);
    
    // محاسبه نرخ کمیسیون (تبدیل درصد به اعشار)
    $commissionRate = $referrerPercentage / 100;
    
    // رتبه‌بندی معرف‌ها بر اساس مجموع فروش با محاسبه کمیسیون
    $sql2 = "
        SELECT 
            r.name,
            r.phone,
            COUNT(c.id) AS sales_count,
            COALESCE(SUM(c.total_amount - COALESCE(c.discount_amount, 0)), 0) AS total_sales,
            COALESCE(SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * " . floatval($commissionRate) . "), 0) AS total_commission
        FROM referrers r
        LEFT JOIN customers c ON c.referrer_id = r.id
        GROUP BY r.id, r.name, r.phone
        HAVING sales_count > 0
        ORDER BY total_sales DESC
        LIMIT 20
    ";
    
    error_log("get_ref_ranking.php: اجرای کوئری رتبه‌بندی: " . $sql2);
    $db->query($sql2);
    
    $referrers = $db->getAll();
    error_log("get_ref_ranking.php: تعداد معرف‌های دریافت شده: " . count($referrers));
    
    $response = [
        'success' => true,
        'referrers' => $referrers,
        'debug' => [
            'commission_rate' => $commissionRate,
            'referrer_count' => count($referrers)
        ]
    ];
    
    error_log("get_ref_ranking.php: پاسخ ارسال شد - موفق");
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    error_log("get_ref_ranking.php: خطا - " . $e->getMessage());
    error_log("get_ref_ranking.php: Stack trace - " . $e->getTraceAsString());
    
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
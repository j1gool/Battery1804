<?php
/**
 * دریافت رتبه‌بندی منیجرها بر اساس مجموع فروش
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
error_log("get_manager_ranking.php: شروع درخواست - " . date('Y-m-d H:i:s'));

try {
    $db = Database::getInstance();
    error_log("get_manager_ranking.php: اتصال به دیتابیس موفق");
    
    // دریافت درصد کمیسیون منیجر از تنظیمات
    $sql1 = "
        SELECT setting_value 
        FROM commission_settings 
        WHERE setting_key = 'manager_percentage' 
        LIMIT 1
    ";
    
    error_log("get_manager_ranking.php: اجرای کوئری تنظیمات: " . $sql1);
    $db->query($sql1);
    $managerRate = $db->getOne();
    $managerPercentage = !empty($managerRate) ? floatval($managerRate['setting_value']) : 3; // پیش‌فرض 3%
    
    error_log("get_manager_ranking.php: درصد کمیسیون منیجر: " . $managerPercentage);
    
    // محاسبه نرخ کمیسیون (تبدیل درصد به اعشار)
    $commissionRate = $managerPercentage / 100;
    
    // دریافت رتبه‌بندی منیجرها بر اساس فروش واقعی از جدول customers
    // محاسبه مجموع فروش از طریق معرف‌های هر منیجر + فروش مستقیم
    $sql2 = "
        SELECT 
            u.id,
            u.name,
            u.phone,
            -- تعداد کل فاکتورها (معرف + مستقیم)
            COALESCE(COUNT(DISTINCT c.id), 0) + COALESCE(COUNT(DISTINCT cm.customer_id), 0) AS invoice_count,
            -- مجموع فروش (معرف + مستقیم)
            COALESCE(SUM(c.total_amount - COALESCE(c.discount_amount, 0)), 0) + 
            COALESCE(SUM(cm.sale_amount), 0) AS total_sales,
            -- کمیسیون کل
            COALESCE(SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * " . floatval($commissionRate) . "), 0) + 
            COALESCE(SUM(cm.referrer_commission), 0) AS total_commission,
            -- تعداد معرف‌ها
            COALESCE(COUNT(DISTINCT r.id), 0) AS referrer_count,
            -- فروش مستقیم (فاکتورهایی که referrer_id = NULL)
            COALESCE(COUNT(DISTINCT cm.customer_id), 0) AS direct_sale_count,
            COALESCE(SUM(cm.sale_amount), 0) AS direct_sale_amount,
            COALESCE(SUM(cm.referrer_commission), 0) AS direct_sale_commission
        FROM users u
        LEFT JOIN referrers r ON r.manager_id = u.id
        LEFT JOIN customers c ON c.referrer_id = r.id
        -- JOIN برای فروش‌های مستقیم (referrer_id = NULL)
        LEFT JOIN commissions cm ON cm.manager_id = u.id AND cm.referrer_id IS NULL
        WHERE u.role IN ('manager', 'operator')
        GROUP BY u.id, u.name, u.phone
        ORDER BY total_sales DESC, invoice_count DESC
    ";
    
    error_log("get_manager_ranking.php: اجرای کوئری رتبه‌بندی: " . $sql2);
    $db->query($sql2);
    $managers = $db->getAll();
    
    error_log("get_manager_ranking.php: تعداد منیجرهای دریافت شده: " . count($managers));
    
    $response = [
        'success' => true,
        'managers' => $managers,
        'debug' => [
            'commission_rate' => $commissionRate,
            'manager_count' => count($managers)
        ]
    ];
    
    error_log("get_manager_ranking.php: پاسخ ارسال شد - موفق");
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    error_log("get_manager_ranking.php: خطا - " . $e->getMessage());
    error_log("get_manager_ranking.php: Stack trace - " . $e->getTraceAsString());
    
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
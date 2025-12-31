<?php
/**
 * دریافت آمار مالی برای تب گردش مالی
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/includes/jalali_date.php';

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
error_log("get_financial_stats.php: شروع درخواست - " . date('Y-m-d H:i:s'));

try {
    $db = Database::getInstance();
    error_log("get_financial_stats.php: اتصال به دیتابیس موفق");
    
    // آمار کلی فروش (از جدول customers)
    $sql1 = "
        SELECT 
            COUNT(id) AS total_invoices,
            COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) AS total_sales
        FROM customers
    ";
    
    error_log("get_financial_stats.php: اجرای کوئری آمار کلی: " . $sql1);
    $db->query($sql1);
    $stats = $db->getOne();
    error_log("get_financial_stats.php: آمار کلی دریافت شد - فروش کل: " . ($stats['total_sales'] ?? 0));
    
    // محاسبه میانگین روزانه
    $sql2 = "
        SELECT 
            COUNT(DISTINCT DATE(created_at)) AS active_days
        FROM customers
    ";
    
    error_log("get_financial_stats.php: اجرای کوئری روزهای فعال: " . $sql2);
    $db->query($sql2);
    $activeDays = $db->getOne()['active_days'];
    error_log("get_financial_stats.php: تعداد روزهای فعال: " . $activeDays);
    
    // میانگین روزانه = مجموع فروش / تعداد روزهای فعال
    $avgDaily = $activeDays > 0 ? intval($stats['total_sales'] / $activeDays) : 0;
    error_log("get_financial_stats.php: میانگین روزانه محاسبه شد: " . $avgDaily);
    
    // داده‌های نمودار (آخرین 7 روز)
    $sql3 = "
        SELECT 
            DATE(created_at) AS date,
            COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) AS amount
        FROM customers
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date ASC
    ";
    
    error_log("get_financial_stats.php: اجرای کوئری نمودار: " . $sql3);
    $db->query($sql3);
    $chartData = $db->getAll();
    error_log("get_financial_stats.php: داده‌های نمودار دریافت شد - تعداد: " . count($chartData));
    
    // فرمت کردن داده‌های نمودار به شمسی
    $formattedChartData = [];
    foreach ($chartData as $item) {
        // تبدیل تاریخ میلادی به شمسی
        $jalaliDate = gregorianToJalaliDateOnly($item['date']);
        $formattedChartData[] = [
            'date' => $jalaliDate,
            'amount' => (int)$item['amount']
        ];
    }
    
    error_log("get_financial_stats.php: تبدیل تاریخ‌های نمودار انجام شد");
    
    $response = [
        'success' => true,
        'total_sales' => (int)$stats['total_sales'],
        'avg_daily' => $avgDaily,
        'total_invoices' => (int)$stats['total_invoices'],
        'chart_data' => $formattedChartData,
        'debug' => [
            'active_days' => $activeDays,
            'chart_points' => count($formattedChartData)
        ]
    ];
    
    error_log("get_financial_stats.php: پاسخ ارسال شد - موفق");
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    error_log("get_financial_stats.php: خطا - " . $e->getMessage());
    error_log("get_financial_stats.php: Stack trace - " . $e->getTraceAsString());
    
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

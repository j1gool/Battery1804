<?php
/**
 * دریافت آمار مالی برای تب گردش مالی
 */
require_once dirname(dirname(__DIR__)) . '/config.php';
require_once dirname(dirname(__DIR__)) . '/includes/jalali_date.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $db = Database::getInstance();
    
    // آمار کلی فروش (از جدول customers)
    $db->query("
        SELECT 
            COUNT(id) AS total_invoices,
            COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) AS total_sales
        FROM customers
    ");
    
    $stats = $db->getOne();
    
    // محاسبه میانگین روزانه
    // تعداد روزهای مختلف که فاکتور ثبت شده
    $db->query("
        SELECT 
            COUNT(DISTINCT DATE(created_at)) AS active_days
        FROM customers
    ");
    $activeDays = $db->getOne()['active_days'];
    
    // میانگین روزانه = مجموع فروش / تعداد روزهای فعال
    $avgDaily = $activeDays > 0 ? intval($stats['total_sales'] / $activeDays) : 0;
    
    // داده‌های نمودار (آخرین 7 روز)
    $db->query("
        SELECT 
            DATE(created_at) AS date,
            COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) AS amount
        FROM customers
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date ASC
    ");
    
    $chartData = $db->getAll();
    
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
    
    echo json_encode([
        'success' => true,
        'total_sales' => (int)$stats['total_sales'],
        'avg_daily' => $avgDaily,
        'total_invoices' => (int)$stats['total_invoices'],
        'chart_data' => $formattedChartData
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
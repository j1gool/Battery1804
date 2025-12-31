<?php
/**
 * دریافت آمار کلی داشبورد
 */
require_once dirname(dirname(__DIR__)) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $db = Database::getInstance();
    
    // تعداد کل مشتریان
    $db->query("SELECT COUNT(*) as total FROM customers");
    $customers = $db->getOne();
    
    // تعداد کل فاکتورها (همان مشتریان)
    $total_invoices = $customers['total'];
    
    // مجموع فروش (با درنظرگیری تخفیف)
    $db->query("SELECT COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) as total FROM customers");
    $sales = $db->getOne();
    
    // تعداد اپراتورها و منیجرها
    $db->query("SELECT COUNT(*) as total FROM users WHERE role IN ('manager', 'operator')");
    $operators = $db->getOne();
    
    // تعداد معرف‌ها
    $db->query("SELECT COUNT(*) as total FROM referrers");
    $referrers = $db->getOne();
    
    // آمار فروش امروز
    $db->query("SELECT COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) as total FROM customers WHERE DATE(created_at) = CURDATE()");
    $today_sales = $db->getOne();
    
    // آمار فروش این ماه
    $db->query("SELECT COALESCE(SUM(total_amount - COALESCE(discount_amount, 0)), 0) as total FROM customers WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
    $month_sales = $db->getOne();
    
    echo json_encode([
        'success' => true,
        'stats' => [
            'total_customers' => (int)$customers['total'],
            'total_invoices' => (int)$total_invoices,
            'total_sales' => (int)$sales['total'],
            'total_operators' => (int)$operators['total'],
            'total_referrers' => (int)$referrers['total'],
            'today_sales' => (int)$today_sales['total'],
            'month_sales' => (int)$month_sales['total']
        ]
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    error_log("Dashboard stats error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'خطا در دریافت آمار: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>

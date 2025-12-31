<?php
/**
 * دریافت رتبه‌بندی معرف‌ها بر اساس فروش
 */
require_once dirname(dirname(__DIR__)) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $db = Database::getInstance();

    // پارامترهای فیلتر
    $period = $_GET['period'] ?? 'all';
    $managerId = isset($_GET['manager_id']) && $_GET['manager_id'] !== '' ? (int)$_GET['manager_id'] : null;

    $periodStart = null;
    switch ($period) {
        case '30d':
            $periodStart = date('Y-m-d 00:00:00', strtotime('-30 days'));
            break;
        case '90d':
            $periodStart = date('Y-m-d 00:00:00', strtotime('-90 days'));
            break;
        case '365d':
            $periodStart = date('Y-m-01 00:00:00', strtotime('first day of january'));
            break;
        default:
            $periodStart = null;
    }
    
    // دریافت درصد کمیسیون معرف از تنظیمات
    $db->query("
        SELECT setting_value 
        FROM commission_settings 
        WHERE setting_key = 'referrer_percentage' 
        LIMIT 1
    ");
    $referrerRate = $db->getOne();
    $referrerPercentage = !empty($referrerRate) ? floatval($referrerRate['setting_value']) : 5; // پیش‌فرض 5%
    
    // محاسبه نرخ کمیسیون (تبدیل درصد به اعشار)
    $commissionRate = $referrerPercentage / 100;
    
    $params = [];
    $whereClauses = [];
    $customerDateCondition = '';
    
    if ($periodStart) {
        $customerDateCondition = "AND c.created_at >= :customer_start";
        $params['customer_start'] = $periodStart;
    }
    
    if ($managerId) {
        $whereClauses[] = 'r.manager_id = :manager_id';
        $params['manager_id'] = $managerId;
    }
    
    $whereSql = '';
    if (!empty($whereClauses)) {
        $whereSql = 'WHERE ' . implode(' AND ', $whereClauses);
    }
    
    // رتبه‌بندی معرف‌ها بر اساس تعداد فروش
    $sql = "
        SELECT 
            r.name,
            r.phone,
            COUNT(c.id) AS sales_count,
            COALESCE(SUM(c.total_amount - COALESCE(c.discount_amount, 0)), 0) AS total_sales,
            COALESCE(SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * " . floatval($commissionRate) . "), 0) AS total_commission
        FROM referrers r
        LEFT JOIN customers c ON c.referrer_id = r.id {$customerDateCondition}
        {$whereSql}
        GROUP BY r.id, r.name, r.phone
        HAVING sales_count > 0
        ORDER BY sales_count DESC, total_sales DESC
        LIMIT 50
    ";
    
    $db->query($sql, $params);
    
    $referrers = $db->getAll();
    
    echo json_encode([
        'success' => true,
        'referrers' => $referrers
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
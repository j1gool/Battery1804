<?php
/**
 * دریافت رتبه‌بندی منیجرها بر اساس مجموع فروش
 */
require_once dirname(dirname(__DIR__)) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $db = Database::getInstance();
    
    $period = $_GET['period'] ?? 'all';
    $roleFilter = $_GET['role'] ?? '';
    
    $periodStart = null;
    switch ($period) {
        case '30d':
            $periodStart = date('Y-m-d 00:00:00', strtotime('-30 days'));
            break;
        case '90d':
            $periodStart = date('Y-m-d 00:00:00', strtotime('-90 days'));
            break;
        case '365d':
            $periodStart = date('Y-01-01 00:00:00');
            break;
        default:
            $periodStart = null;
    }
    
    // دریافت درصد کمیسیون منیجر از تنظیمات
    $db->query("
        SELECT setting_value 
        FROM commission_settings 
        WHERE setting_key = 'manager_percentage' 
        LIMIT 1
    ");
    $managerRate = $db->getOne();
    $managerPercentage = !empty($managerRate) ? floatval($managerRate['setting_value']) : 3; // پیش‌فرض 3%
    
    // محاسبه نرخ کمیسیون (تبدیل درصد به اعشار)
    $commissionRate = $managerPercentage / 100;
    
    $params = [];
    $customerDateCondition = '';
    $commissionDateCondition = '';
    
    if ($periodStart) {
        $customerDateCondition = "AND c.created_at >= :customer_start";
        $commissionDateCondition = "AND cm.created_at >= :commission_start";
        $params['customer_start'] = $periodStart;
        $params['commission_start'] = $periodStart;
    }
    
    $whereClauses = ["u.role IN ('manager', 'operator')"];
    if ($roleFilter === 'manager' || $roleFilter === 'operator') {
        $whereClauses[] = "u.role = :role";
        $params['role'] = $roleFilter;
    }
    
    $whereSql = implode(' AND ', $whereClauses);
    
    // دریافت رتبه‌بندی منیجرها بر اساس فروش واقعی از جدول customers
    // محاسبه مجموع فروش از طریق معرف‌های هر منیجر + فروش مستقیم
    $sql = "
        SELECT 
            u.id,
            u.name,
            u.phone,
            COALESCE(COUNT(DISTINCT c.id), 0) + COALESCE(COUNT(DISTINCT cm.customer_id), 0) AS invoice_count,
            COALESCE(SUM(c.total_amount - COALESCE(c.discount_amount, 0)), 0) + 
            COALESCE(SUM(cm.sale_amount), 0) AS total_sales,
            COALESCE(SUM((c.total_amount - COALESCE(c.discount_amount, 0)) * " . floatval($commissionRate) . "), 0) + 
            COALESCE(SUM(cm.referrer_commission), 0) AS total_commission,
            COALESCE(COUNT(DISTINCT r.id), 0) AS referrer_count,
            COALESCE(COUNT(DISTINCT cm.customer_id), 0) AS direct_sale_count,
            COALESCE(SUM(cm.sale_amount), 0) AS direct_sale_amount,
            COALESCE(SUM(cm.referrer_commission), 0) AS direct_sale_commission
        FROM users u
        LEFT JOIN referrers r ON r.manager_id = u.id
        LEFT JOIN customers c ON c.referrer_id = r.id {$customerDateCondition}
        LEFT JOIN commissions cm ON cm.manager_id = u.id AND cm.referrer_id IS NULL {$commissionDateCondition}
        WHERE {$whereSql}
        GROUP BY u.id, u.name, u.phone
        ORDER BY invoice_count DESC, total_sales DESC
    ";
    
    $db->query($sql, $params);
    $managers = $db->getAll();
    
    echo json_encode([
        'success' => true,
        'managers' => $managers
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
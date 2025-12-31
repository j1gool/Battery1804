<?php
/**
 * دریافت آمار اپراتور شامل معرف‌ها و فروش‌ها
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    // Debug all received parameters
    error_log('All GET parameters: ' . print_r($_GET, true));
    
    $managerId = intval($_GET['id'] ?? 0);
    
    // Debug logging
    error_log('Received ID: ' . ($_GET['id'] ?? 'null'));
    error_log('Parsed Manager ID: ' . $managerId);
    
    if (!$managerId || $managerId <= 0) {
        throw new Exception('شناسه اپراتور مشخص نشده است یا نامعتبر است');
    }
    
    $db = Database::getInstance();
    
    // دریافت اطلاعات اپراتور
    $db->query("
        SELECT id, name, phone, role
        FROM users 
        WHERE id = :managerId AND role IN ('manager', 'operator')
    ", ['managerId' => $managerId]);
    
    $manager = $db->getOne();
    
    if (!$manager) {
        throw new Exception('اپراتور یافت نشد');
    }
    
    // دریافت آمار کلی (درنظرگیری تخفیف در محاسبه فروش)
    // شامل فروش منیجر به صورت مستقیم (بدون معرف) و فروش از طریق معرف‌ها
    $db->query("
        SELECT 
            COUNT(DISTINCT r.id) AS total_referrers,
            COALESCE(
                (SELECT SUM(c1.total_amount - COALESCE(c1.discount_amount, 0)) 
                 FROM customers c1 
                 WHERE c1.referrer_id IN (
                     SELECT r1.id FROM referrers r1 WHERE r1.manager_id = :mid
                 )),
                0
            ) AS referrer_sales,
            COALESCE(
                (SELECT SUM(cm.sale_amount)
                 FROM commissions cm
                 WHERE cm.manager_id = :mid2 AND cm.referrer_id IS NULL),
                0
            ) AS direct_sales,
            COALESCE(
                (SELECT COUNT(*)
                 FROM commissions cm
                 WHERE cm.manager_id = :mid3 AND cm.referrer_id IS NULL),
                0
            ) AS direct_sales_count
        FROM referrers r
        WHERE r.manager_id = :managerId
    ", ['mid' => $managerId, 'mid2' => $managerId, 'mid3' => $managerId, 'managerId' => $managerId]);
    
    $stats = $db->getOne();
    
    // محاسبه کل فروش
    $stats['total_sales'] = (int)$stats['referrer_sales'] + (int)$stats['direct_sales'];
    
    // دریافت لیست معرف‌ها با آمار فروش (درنظرگیری تخفیف)
    $db->query("
        SELECT 
            r.id,
            r.name AS ref_name,
            r.phone AS ref_phone,
            COUNT(c.id) AS sales_count,
            COALESCE(SUM(c.total_amount - COALESCE(c.discount_amount, 0)), 0) AS total_sales
        FROM referrers r
        LEFT JOIN customers c ON c.referrer_id = r.id
        WHERE r.manager_id = :managerId
        GROUP BY r.id, r.name, r.phone
        ORDER BY total_sales DESC
    ", ['managerId' => $managerId]);
    
    $referrers = $db->getAll();
    
    // دریافت لیست فروش‌های مستقیم (بدون معرف)
    // استفاده از جدول commissions برای یافتن فروش‌های مستقیم
    $db->query("
        SELECT 
            c.id,
            c.invoice_number,
            c.name AS customer_name,
            c.phone AS customer_phone,
            c.total_amount,
            c.discount_amount,
            cm.sale_amount AS final_amount,
            c.purchase_date,
            c.created_at
        FROM commissions cm
        INNER JOIN customers c ON cm.customer_id = c.id
        WHERE cm.manager_id = :managerId AND cm.referrer_id IS NULL
        ORDER BY c.created_at DESC
        LIMIT 50
    ", ['managerId' => $managerId]);
    
    $directSales = $db->getAll();
    
    // Debug logging
    error_log('Manager ID: ' . $managerId);
    error_log('Direct Sales Count from DB: ' . count($directSales));
    error_log('Direct Sales Data: ' . print_r($directSales, true));
    
    // تبدیل تاریخ‌ها به شمسی برای فروش‌های مستقیم
    require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/includes/jalali_date.php';
    
    foreach ($directSales as &$sale) {
        // purchase_date قبلاً به فرمت شمسی ذخیره شده (مثل 1404/09/14)
        // فقط نیاز به فرمت‌دهی دارد
        if (!empty($sale['purchase_date']) && strpos($sale['purchase_date'], '/') !== false) {
            // تاریخ قبلاً شمسی است
            $sale['purchase_date_jalali'] = $sale['purchase_date'];
        } else {
            // تبدیل created_at از میلادی به شمسی
            $sale['purchase_date_jalali'] = JalaliDate::toJalali($sale['created_at'], 'Y/m/d');
        }
    }
    unset($sale);
    
    echo json_encode([
        'success' => true,
        'manager_name' => $manager['name'],
        'manager_phone' => $manager['phone'],
        'total_referrers' => (int)$stats['total_referrers'],
        'total_sales' => (int)$stats['total_sales'],
        'referrer_sales' => (int)$stats['referrer_sales'],
        'direct_sales' => (int)$stats['direct_sales'],
        'direct_sales_count' => (int)$stats['direct_sales_count'],
        'referrers' => $referrers,
        'direct_sales_list' => $directSales
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>

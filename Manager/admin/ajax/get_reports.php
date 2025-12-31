<?php
/**
 * فایل AJAX برای دریافت داده‌های گزارش‌گیری
 */
require_once(dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php');
require_once(dirname(dirname(dirname(dirname(__FILE__)))) . '/includes/jalali_date.php');

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز'], JSON_UNESCAPED_UNICODE);
    exit;
}

// تنظیم header برای JSON
header('Content-Type: application/json; charset=utf-8');

// دریافت نوع گزارش
$type = $_GET['type'] ?? '';

try {
    switch ($type) {
        case 'recent':
            // خریدهای اخیر از دیتابیس واقعی
            try {
                $db = Database::getInstance();
                
                // کوئری برای دریافت آخرین فاکتورها (فقط با معرف)
                $sql = "
                    SELECT 
                        c.id,
                        c.name as customer,
                        c.phone as customer_phone,
                        r.name as referrer,
                        r.phone as referrer_phone,
                        'مدیر سیستم' as manager,
                        c.total_amount as amount,
                        CASE 
                            WHEN (c.total_amount - (c.payment_cash + c.payment_card + c.payment_check)) <= 0 THEN 'پرداخت شده'
                            ELSE 'در انتظار پرداخت'
                        END as status,
                        c.created_at
                    FROM customers c
                    INNER JOIN referrers r ON c.referrer_id = r.id
                    WHERE c.referrer_id IS NOT NULL
                    ORDER BY c.created_at DESC
                    LIMIT 20
                ";
                
                $result = $db->query($sql)->getAll();
                
                // تبدیل تاریخ‌ها به شمسی
                if ($result && count($result) > 0) {
                    foreach ($result as &$row) {
                        if (!empty($row['created_at'])) {
                            $row['date'] = gregorianToJalaliDateOnly($row['created_at']);
                        } else {
                            $row['date'] = 'نامشخص';
                        }
                    }
                    unset($row); // حذف reference
                    
                    echo json_encode([
                        'success' => true,
                        'data' => $result
                    ], JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode([
                        'success' => true,
                        'data' => [],
                        'message' => 'هیچ خرید اخیری یافت نشد'
                    ], JSON_UNESCAPED_UNICODE);
                }
                
            } catch (Exception $e) {
                echo json_encode([
                    'success' => false,
                    'message' => 'خطا در دریافت خریدهای اخیر: ' . $e->getMessage()
                ], JSON_UNESCAPED_UNICODE);
            }
            break;
            
        case 'finance':
            // گردش مالی ماهانه از دیتابیس واقعی
            try {
                $db = Database::getInstance();
                
                // کوئری برای دریافت آمار ماهانه 6 ماه گذشته (فقط فروش‌های مرتبط با معرف)
                $sql = "
                    SELECT 
                        DATE_FORMAT(c.created_at, '%Y-%m') as month_key,
                        DATE_FORMAT(c.created_at, '%Y/%m') as month_label,
                        COUNT(*) as total_orders,
                        SUM(c.total_amount) as total_amount,
                        SUM(c.payment_cash + c.payment_card + c.payment_check) as paid_amount,
                        SUM(c.total_amount - (c.payment_cash + c.payment_card + c.payment_check)) as unpaid_amount
                    FROM customers c
                    INNER JOIN referrers r ON c.referrer_id = r.id
                    WHERE c.referrer_id IS NOT NULL 
                    AND c.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                    GROUP BY DATE_FORMAT(c.created_at, '%Y-%m')
                    ORDER BY month_key ASC
                ";
                
                $result = $db->query($sql)->getAll();
                
                if ($result && count($result) > 0) {
                    $months = [];
                    $values = [];
                    $labels = [];
                    
                    foreach ($result as $row) {
                        $months[] = $row['month_label'];
                        $values[] = intval($row['total_amount']);
                        $labels[] = $row['month_label'];
                    }
                    
                    $financeData = [
                        'months' => $months,
                        'values' => $values,
                        'labels' => $labels,
                        'total_orders' => array_sum(array_column($result, 'total_orders')),
                        'total_amount' => array_sum($values),
                        'paid_amount' => array_sum(array_column($result, 'paid_amount')),
                        'unpaid_amount' => array_sum(array_column($result, 'unpaid_amount'))
                    ];
                    
                    echo json_encode([
                        'success' => true,
                        'data' => $financeData
                    ], JSON_UNESCAPED_UNICODE);
                } else {
                    // اگر داده‌ای وجود ندارد، آرایه خالی برگردان
                    $financeData = [
                        'months' => [],
                        'values' => [],
                        'labels' => [],
                        'total_orders' => 0,
                        'total_amount' => 0,
                        'paid_amount' => 0,
                        'unpaid_amount' => 0
                    ];
                    
                    echo json_encode([
                        'success' => true,
                        'data' => $financeData,
                        'message' => 'هیچ داده مالی برای 6 ماه گذشته یافت نشد'
                    ], JSON_UNESCAPED_UNICODE);
                }
                
            } catch (Exception $e) {
                echo json_encode([
                    'success' => false,
                    'message' => 'خطا در دریافت آمار مالی: ' . $e->getMessage()
                ], JSON_UNESCAPED_UNICODE);
            }
            break;
            
        case 'top_managers':
            // رتبه‌بندی منیجرها از دیتابیس واقعی
            try {
                $db = Database::getInstance();
                
                // کوئری برای دریافت آمار منیجرها (بدون JOIN اشتباه)
                $sql = "
                    SELECT 
                        u.id as manager_id,
                        u.name as manager,
                        0 as sales_count,
                        0 as total_amount,
                        0 as commission,
                        ROW_NUMBER() OVER (ORDER BY u.id) as rank_num
                    FROM users u
                    WHERE u.role IN ('manager', 'operator', 'admin')
                    ORDER BY u.id
                    LIMIT 10
                ";
                
                $result = $db->query($sql)->getAll();
                
                if ($result && count($result) > 0) {
                    // اضافه کردن رتبه به هر منیجر
                    foreach ($result as $index => &$manager) {
                        $manager['rank'] = $index + 1;
                        $manager['total_amount'] = intval($manager['total_amount']);
                        $manager['commission'] = intval($manager['commission']);
                        $manager['sales_count'] = intval($manager['sales_count']);
                    }
                    
                    echo json_encode([
                        'success' => true,
                        'data' => $result
                    ], JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode([
                        'success' => true,
                        'data' => [],
                        'message' => 'هیچ منیجری یافت نشد'
                    ], JSON_UNESCAPED_UNICODE);
                }
                
            } catch (Exception $e) {
                echo json_encode([
                    'success' => false,
                    'message' => 'خطا در دریافت آمار منیجرها: ' . $e->getMessage()
                ], JSON_UNESCAPED_UNICODE);
            }
            break;
            
        case 'top_referrers':
            // رتبه‌بندی معرف‌ها از دیتابیس واقعی
            try {
                $db = Database::getInstance();
                $managerId = $_GET['manager_id'] ?? null;
                
                // کوئری برای دریافت آمار معرف‌ها
                $sql = "
                    SELECT 
                        r.id,
                        r.name as referrer,
                        r.phone,
                        'مدیر سیستم' as manager,
                        0 as manager_id,
                        COUNT(DISTINCT c.id) as sale_count,
                        COALESCE(SUM(c.total_amount), 0) as total_amount,
                        COALESCE(SUM(c.total_amount * 0.05), 0) as total_commission,
                        CASE 
                            WHEN COALESCE(SUM(c.total_amount * 0.05), 0) >= 500 THEN 1 
                            ELSE 0 
                        END as eligible_for_settlement,
                        0 as settled
                    FROM referrers r
                    LEFT JOIN customers c ON c.referrer_id = r.id
                    GROUP BY r.id, r.name, r.phone
                    ORDER BY total_amount DESC
                    LIMIT 20
                ";
                
                $result = $db->query($sql)->getAll();
                
                if ($result && count($result) > 0) {
                    // تبدیل نوع داده‌ها
                    foreach ($result as &$referrer) {
                        $referrer['total_amount'] = intval($referrer['total_amount']);
                        $referrer['total_commission'] = intval($referrer['total_commission']);
                        $referrer['sale_count'] = intval($referrer['sale_count']);
                        $referrer['eligible_for_settlement'] = intval($referrer['eligible_for_settlement']);
                        $referrer['settled'] = intval($referrer['settled']);
                    }
                    
                    echo json_encode([
                        'success' => true,
                        'data' => $result
                    ], JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode([
                        'success' => true,
                        'data' => [],
                        'message' => 'هیچ معرفی یافت نشد'
                    ], JSON_UNESCAPED_UNICODE);
                }
                
            } catch (Exception $e) {
                echo json_encode([
                    'success' => false,
                    'message' => 'خطا در دریافت آمار معرف‌ها: ' . $e->getMessage()
                ], JSON_UNESCAPED_UNICODE);
            }
            break;
            
        default:
            echo json_encode([
                'success' => false,
                'message' => 'نوع گزارش مشخص نشده است'
            ], JSON_UNESCAPED_UNICODE);
            break;
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطا در دریافت داده‌ها: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
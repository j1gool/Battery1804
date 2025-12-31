<?php
/**
 * دریافت فعالیت‌های اخیر با صفحه‌بندی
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
error_log("get_recent_activity.php: شروع درخواست - " . date('Y-m-d H:i:s'));

try {
    $db = Database::getInstance();
    error_log("get_recent_activity.php: اتصال به دیتابیس موفق");
    
    // پارامترهای صفحه‌بندی
    $limit = 7; // تعداد آیتم در هر صفحه
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $start = ($page - 1) * $limit;
    
    error_log("get_recent_activity.php: صفحه: $page, شروع: $start, محدودیت: $limit");
    
    // دریافت مشتریان اخیر با جزئیات کامل
    $sql = "
        SELECT 
            c.id,
            c.name,
            c.phone,
            c.total_amount,
            c.discount_amount,
            c.created_at,
            r.name as referrer_name,
            r.referral_code,
            u.name as manager_name
        FROM customers c
        LEFT JOIN referrers r ON r.id = c.referrer_id
        LEFT JOIN users u ON u.id = r.manager_id
        ORDER BY c.created_at DESC 
        LIMIT $start, $limit
    ";
    
    error_log("get_recent_activity.php: اجرای کوئری: " . $sql);
    $db->query($sql);
    $customers = $db->getAll();
    
    // تعداد کل مشتریان برای صفحه‌بندی
    $db->query("SELECT COUNT(*) as total FROM customers");
    $total_customers = $db->getOne()['total'];
    $total_pages = ceil($total_customers / $limit);
    
    error_log("get_recent_activity.php: تعداد مشتریان دریافت شده: " . count($customers));
    error_log("get_recent_activity.php: تعداد کل مشتریان: $total_customers, تعداد صفحات: $total_pages");
    
    // تبدیل داده‌ها
    $activities = [];
    foreach ($customers as $customer) {
        $time_ago = '';
        $created_time = strtotime($customer['created_at']);
        $now = time();
        $diff = $now - $created_time;
        
        if ($diff < 3600) { // کمتر از یک ساعت
            $minutes = floor($diff / 60);
            $time_ago = $minutes > 0 ? $minutes . ' دقیقه پیش' : 'همین الان';
        } elseif ($diff < 86400) { // کمتر از یک روز
            $hours = floor($diff / 3600);
            $time_ago = $hours . ' ساعت پیش';
        } else { // بیشتر از یک روز
            $time_ago = gregorianToJalaliDateOnly($customer['created_at']);
        }
        
        $final_amount = $customer['total_amount'] - ($customer['discount_amount'] ?? 0);
        
        $activities[] = [
            'id' => $customer['id'],
            'type' => 'customer',
            'title' => 'مشتری جدید: ' . $customer['name'],
            'subtitle' => $customer['phone'],
            'icon' => 'fa-user-plus',
            'time' => $time_ago,
            'amount' => number_format($final_amount) . ' ریال',
            'referrer' => $customer['referrer_name'] ?? 'بدون معرف',
            'referral_code' => $customer['referral_code'] ?? '',
            'manager' => $customer['manager_name'] ?? 'مدیر سیستم',
            'created_at' => $customer['created_at']
        ];
    }
    
    error_log("get_recent_activity.php: تبدیل داده‌ها انجام شد");
    
    $response = [
        'success' => true,
        'activities' => $activities,
        'pagination' => [
            'current_page' => $page,
            'total_pages' => $total_pages,
            'total_items' => $total_customers,
            'items_per_page' => $limit,
            'has_next' => $page < $total_pages,
            'has_prev' => $page > 1
        ],
        'debug' => [
            'start' => $start,
            'limit' => $limit,
            'count' => count($activities)
        ]
    ];
    
    error_log("get_recent_activity.php: پاسخ ارسال شد - موفق");
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    error_log("get_recent_activity.php: خطا - " . $e->getMessage());
    error_log("get_recent_activity.php: Stack trace - " . $e->getTraceAsString());
    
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
<?php
/**
 * دریافت تاریخچه تسویه حساب‌ها
 */
require_once(__DIR__ . '/../../../config.php');

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'دسترسی غیرمجاز']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

try {
    $db = Database::getInstance();
    
    // دریافت پارامترهای فیلتر
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $perPage = 20;
    $offset = ($page - 1) * $perPage;
    
    // دریافت تاریخچه تسویه‌ها با JOIN برای نام کاربر
    $query = "
        SELECT 
            s.id,
            s.user_id,
            s.role,
            s.amount,
            s.settled_sales_count,
            s.average_sale_amount,
            s.settled_at,
            s.note,
            s.admin_id,
            COALESCE(u.name, r.name) as user_name,
            COALESCE(u.phone, r.phone) as user_phone,
            admin.name as admin_name
        FROM settlements s
        LEFT JOIN users u ON s.user_id = u.id AND s.role = 'manager'
        LEFT JOIN referrers r ON s.user_id = r.id AND s.role = 'introducer'
        LEFT JOIN users admin ON s.admin_id = admin.id
        ORDER BY s.settled_at DESC
        LIMIT :limit OFFSET :offset
    ";
    
    $db->query($query, [
        'limit' => $perPage,
        'offset' => $offset
    ]);
    
    $settlements = $db->getAll();
    
    // تبدیل تاریخ میلادی به شمسی
    require_once __DIR__ . '/../../../includes/jalali_date.php';
    
    foreach ($settlements as &$settlement) {
        $timestamp = strtotime($settlement['settled_at']);
        $settlement['settled_at_jalali'] = gregorianToJalaliDateOnly($settlement['settled_at']);
        $settlement['settled_at_time'] = date('H:i', $timestamp);
        $settlement['role_label'] = $settlement['role'] === 'manager' ? 'منیجر' : 'معرف';
    }
    
    // دریافت تعداد کل رکوردها
    $countQuery = "SELECT COUNT(*) as total FROM settlements";
    $db->query($countQuery);
    $countResult = $db->getOne();
    $totalRecords = $countResult['total'] ?? 0;
    $totalPages = ceil($totalRecords / $perPage);
    
    echo json_encode([
        'success' => true,
        'data' => [
            'settlements' => $settlements,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_records' => $totalRecords,
                'per_page' => $perPage
            ]
        ]
    ]);
    
} catch (Exception $e) {
    error_log("Settlement history error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'خطا در دریافت تاریخچه: ' . $e->getMessage()]);
}
?>

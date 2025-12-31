<?php
/**
 * دریافت جزئیات پورسانت
 * فاز ۴: پنل پرداخت و تسویه
 */
require_once dirname(__DIR__) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    $response['message'] = 'درخواست نامعتبر است.';
    echo json_encode($response);
    exit;
}

// بررسی دسترسی ادمین
if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
    $response['message'] = 'دسترسی غیرمجاز.';
    echo json_encode($response);
    exit;
}

try {
    $db = Database::getInstance();
    
    $commissionId = (int)($_GET['commission_id'] ?? 0);
    
    if ($commissionId <= 0) {
        $response['message'] = 'شناسه پورسانت نامعتبر است.';
        echo json_encode($response);
        exit;
    }
    
    // دریافت اطلاعات پورسانت
    $db->query("
        SELECT c.*, s.invoice_number, s.sale_date, s.total_amount,
               r.name as referrer_name, r.phone as referrer_phone, r.referral_code,
               u.name as manager_name, u.phone as manager_phone
        FROM commissions c
        JOIN sales s ON s.id = c.sale_id
        JOIN referrers r ON r.id = c.referrer_id
        JOIN users u ON u.id = c.manager_id
        WHERE c.id = :commissionId
    ", ['commissionId' => $commissionId]);
    
    $commission = $db->getOne();
    
    if (!$commission) {
        $response['message'] = 'پورسانت یافت نشد.';
        echo json_encode($response);
        exit;
    }
    
    // دریافت لاگ‌های پورسانت
    $db->query("
        SELECT cl.*, u.name as created_by_name
        FROM commission_logs cl
        LEFT JOIN users u ON u.id = cl.created_by
        WHERE cl.commission_id = :commissionId
        ORDER BY cl.created_at DESC
    ", ['commissionId' => $commissionId]);
    
    $logs = $db->getAll();
    
    // دریافت پرداخت‌ها
    $db->query("
        SELECT p.*, u.name as paid_by_name
        FROM payouts p
        LEFT JOIN users u ON u.id = p.paid_by
        WHERE p.commission_id = :commissionId
        ORDER BY p.created_at DESC
    ", ['commissionId' => $commissionId]);
    
    $payouts = $db->getAll();
    
    $response['success'] = true;
    $response['commission'] = $commission;
    $response['logs'] = $logs;
    $response['payouts'] = $payouts;
    
} catch (Exception $e) {
    $response['message'] = 'خطا در دریافت اطلاعات: ' . $e->getMessage();
    Utils::logCommissionError("خطا در دریافت جزئیات پورسانت: " . $e->getMessage());
}

echo json_encode($response);
?>

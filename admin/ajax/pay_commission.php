<?php
/**
 * پرداخت پورسانت معرف یا منیجر
 */
require_once dirname(dirname(__DIR__)) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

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

// بررسی CSRF token
if (!Utils::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'توکن امنیتی نامعتبر'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = Database::getInstance();
    
    $commissionId = $_POST['commission_id'] ?? '';
    $paidTo = $_POST['paid_to'] ?? '';
    $amount = $_POST['amount'] ?? 0;
    $note = $_POST['note'] ?? '';
    
    if (empty($commissionId) || empty($paidTo) || empty($amount)) {
        throw new Exception('اطلاعات ناقص است');
    }
    
    // بروزرسانی وضعیت پورسانت در جدول customers
    $statusField = $paidTo === 'referrer' ? 'referrer_status' : 'manager_status';
    
    $db->query("
        UPDATE customers 
        SET {$statusField} = 'paid',
            {$statusField}_paid_at = NOW(),
            {$statusField}_note = :note
        WHERE id = :commissionId
    ", [
        'note' => $note,
        'commissionId' => $commissionId
    ]);
    
    if ($db->rowCount() > 0) {
        echo json_encode([
            'success' => true,
            'message' => 'پورسانت با موفقیت پرداخت شد'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        throw new Exception('خطا در بروزرسانی وضعیت پورسانت');
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>

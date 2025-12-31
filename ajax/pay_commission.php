<?php
/**
 * فایل پرداخت پورسانت
 * فاز ۲: یکپارچه‌سازی با سیستم پورسانت
 */
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/Manager/services/CommissionService.php';

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'درخواست نامعتبر است.';
    echo json_encode($response);
    exit;
}

// بررسی CSRF
if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
    $response['message'] = 'خطای امنیتی. لطفا صفحه را رفرش کنید.';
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
    $commissionService = new CommissionService();
    
    // دریافت و اعتبارسنجی داده‌ها
    $commissionId = (int)($_POST['commission_id'] ?? 0);
    $paidTo = Utils::sanitize($_POST['paid_to'] ?? ''); // 'referrer' یا 'manager'
    $amount = (float)($_POST['amount'] ?? 0);
    $note = Utils::sanitize($_POST['note'] ?? '');
    $paidBy = $_SESSION['user_id'] ?? 1;
    
    // اعتبارسنجی
    if ($commissionId <= 0) {
        $response['message'] = 'شناسه پورسانت نامعتبر است.';
        echo json_encode($response);
        exit;
    }
    
    if (!in_array($paidTo, ['referrer', 'manager'])) {
        $response['message'] = 'نوع گیرنده نامعتبر است.';
        echo json_encode($response);
        exit;
    }
    
    if ($amount <= 0) {
        $response['message'] = 'مبلغ باید بیشتر از صفر باشد.';
        echo json_encode($response);
        exit;
    }
    
    // بررسی وجود پورسانت
    $db->query("
        SELECT c.*, s.invoice_number, s.sale_date,
               r.name as referrer_name, r.phone as referrer_phone,
               u.name as manager_name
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
    
    // بررسی وضعیت فعلی
    $currentStatus = $commission[$paidTo . '_status'];
    if ($currentStatus === 'paid') {
        $response['message'] = 'این پورسانت قبلاً پرداخت شده است.';
        echo json_encode($response);
        exit;
    }
    
    // بررسی مبلغ
    $expectedAmount = $commission[$paidTo . '_commission'];
    if (abs($amount - $expectedAmount) > 0.01) { // اختلاف کمتر از 1 ریال
        $response['message'] = "مبلغ پرداخت ({$amount}) با مبلغ پورسانت ({$expectedAmount}) مطابقت ندارد.";
        echo json_encode($response);
        exit;
    }
    
    // شروع تراکنش
    $db->beginTransaction();
    
    try {
        // ثبت پرداخت در جدول payouts
        $db->query("
            INSERT INTO payouts (
                commission_id, paid_to, amount, paid_by, 
                paid_at, note, status, created_at
            ) VALUES (
                :commissionId, :paidTo, :amount, :paidBy,
                NOW(), :note, 'completed', NOW()
            )
        ", [
            'commissionId' => $commissionId,
            'paidTo' => $paidTo,
            'amount' => $amount,
            'paidBy' => $paidBy,
            'note' => $note
        ]);
        
        $payoutId = $db->lastInsertId();
        
        // به‌روزرسانی وضعیت پورسانت
        $updateField = $paidTo . '_status';
        $paidAtField = $paidTo . '_paid_at';
        $payoutIdField = $paidTo . '_payout_id';
        
        $db->query("
            UPDATE commissions 
            SET {$updateField} = 'paid', 
                {$paidAtField} = NOW(),
                {$payoutIdField} = :payoutId
            WHERE id = :commissionId
        ", [
            'payoutId' => $payoutId,
            'commissionId' => $commissionId
        ]);
        
        // ثبت لاگ
        $db->query("
            INSERT INTO commission_logs (
                commission_id, action, old_status, new_status,
                amount, description, created_by, created_at
            ) VALUES (
                :commissionId, 'payment_completed', :oldStatus, 'paid',
                :amount, :description, :createdBy, NOW()
            )
        ", [
            'commissionId' => $commissionId,
            'oldStatus' => $currentStatus,
            'amount' => $amount,
            'description' => "پرداخت {$paidTo} - {$note}",
            'createdBy' => $paidBy
        ]);
        
        // تأیید تراکنش
        $db->commit();
        
        // لاگ‌گیری موفقیت
        Utils::logCommissionSuccess(
            "پرداخت پورسانت انجام شد - پورسانت: {$commissionId}, گیرنده: {$paidTo}, مبلغ: {$amount}", 
            $paidBy, 
            $commissionId
        );
        
        $response['success'] = true;
        $response['message'] = 'پرداخت با موفقیت انجام شد.';
        $response['payout_id'] = $payoutId;
        $response['commission_id'] = $commissionId;
        $response['paid_to'] = $paidTo;
        $response['amount'] = $amount;
        
        // اطلاعات اضافی برای نمایش
        $response['referrer_name'] = $commission['referrer_name'];
        $response['manager_name'] = $commission['manager_name'];
        $response['invoice_number'] = $commission['invoice_number'];
        
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    $response['message'] = 'خطا در پرداخت: ' . $e->getMessage();
    Utils::logCommissionError("خطا در پرداخت پورسانت: " . $e->getMessage(), $_SESSION['user_id'] ?? 1);
}

echo json_encode($response);
?>

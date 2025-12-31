<?php
/**
 * پردازش تسویه حساب کاربر
 */
// جلوگیری از نمایش خطاهای PHP
error_reporting(0);
ini_set('display_errors', 0);

require_once(__DIR__ . '/../../config.php');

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

// بررسی CSRF token
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    http_response_code(403);
    echo json_encode(['error' => 'توکن امنیتی نامعتبر']);
    exit;
}

$userId = $_POST['user_id'] ?? null;
$note = $_POST['note'] ?? '';
$settleCountInput = isset($_POST['settle_count']) ? (int)$_POST['settle_count'] : 0;

if (!$userId) {
    http_response_code(400);
    echo json_encode(['error' => 'شناسه کاربر الزامی است']);
    exit;
}

try {
    $db = Database::getInstance();
    
    // شروع تراکنش
    $db->beginTransaction();
    
    // خواندن wallet_balance فعلی کاربر از جدول user_wallets
    $getBalanceQuery = "
        SELECT 
            COALESCE(uw.balance, 0) AS wallet_balance,
            COALESCE(uw.pending_sales_count, 0) AS pending_sales_count,
            COALESCE(uw.lifetime_sales_count, 0) AS lifetime_sales_count,
            COALESCE(uw.notified_count_milestone, 0) AS notified_count_milestone,
            CASE 
                WHEN u.id IS NOT NULL THEN u.role
                WHEN r.id IS NOT NULL THEN 'introducer'
                ELSE NULL
            END AS user_role,
            COALESCE(u.name, r.name) AS user_name
        FROM (
            SELECT ? AS user_id
        ) AS temp
        LEFT JOIN user_wallets uw ON uw.user_id = temp.user_id
        LEFT JOIN users u ON u.id = temp.user_id AND u.role = 'manager'
        LEFT JOIN referrers r ON r.id = temp.user_id
    ";
    
    $userData = $db->query($getBalanceQuery, [$userId])->getOne();
    
    if (!$userData || !$userData['user_role']) {
        $db->rollback();
        http_response_code(404);
        echo json_encode(['error' => 'کاربر یافت نشد']);
        exit;
    }
    
    $walletBalance = (float)$userData['wallet_balance'];
    $pendingSales = (int)$userData['pending_sales_count'];
    $settlementStep = defined('SETTLEMENT_COUNT_STEP') ? max(1, (int)SETTLEMENT_COUNT_STEP) : 5;
    
    if ($pendingSales <= 0) {
        $db->rollback();
        echo json_encode(['error' => 'تعداد فروش در انتظار برای این کاربر صفر است']);
        exit;
    }
    
    $settleCount = $settleCountInput > 0 ? $settleCountInput : $pendingSales;
    
    if ($settleCount > $pendingSales) {
        $db->rollback();
        echo json_encode(['error' => 'تعداد انتخاب شده بیشتر از فروش‌های در انتظار است']);
        exit;
    }
    
    // محاسبه مبلغ تسویه بر اساس موجودی (فقط برای ثبت در تاریخچه)
    $perUnitAmount = $pendingSales > 0 ? $walletBalance / $pendingSales : 0;
    $averageUnitAmount = $pendingSales > 0 ? (int)round($perUnitAmount) : 0;
    $settlementAmount = (int)round($perUnitAmount * $settleCount);
    
    // موجودی را تغییر نمی‌دهیم، فقط pending_sales_count را کم می‌کنیم
    $remainingBalance = $walletBalance; // موجودی تغییر نمی‌کند
    $remainingPending = $pendingSales - $settleCount;
    $newMilestone = $remainingPending > 0 ? intdiv($remainingPending, $settlementStep) : 0;
    $userRole = $userData['user_role'];
    $userName = $userData['user_name'];
    
    // ثبت رکورد جدید در جدول settlements
    $settlementQuery = "
        INSERT INTO settlements (user_id, role, amount, settled_sales_count, average_sale_amount, admin_id, note, settled_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ";
    
    $db->query($settlementQuery, [
        $userId,
        $userRole,
        $settlementAmount,
        $settleCount,
        $averageUnitAmount,
        $_SESSION['user_id'],
        $note
    ]);
    
    $settlementId = $db->lastInsertId();
    
    // ثبت لاگ تسویه در جدول settlement_logs
    $logQuery = "
        INSERT INTO settlement_logs (settlement_id, action, old_amount, new_amount, old_sales_count, new_sales_count, admin_id, note)
        VALUES (?, 'created', ?, ?, ?, ?, ?, ?)
    ";
    
    $db->query($logQuery, [
        $settlementId,
        $walletBalance,
        $remainingBalance,
        $pendingSales,
        $remainingPending,
        $_SESSION['user_id'],
        $note ? $note : 'تسویه حساب انجام شد'
    ]);
    
    // به‌روزرسانی کیف پول
    $walletUpdateQuery = "
        UPDATE user_wallets 
        SET 
            balance = :balance,
            pending_sales_count = :pending_sales,
            last_settlement_at = NOW(),
            notified_count_milestone = :milestone,
            updated_at = NOW()
        WHERE user_id = :user_id
    ";
    
    $db->query($walletUpdateQuery, [
        'balance' => $remainingBalance,
        'pending_sales' => $remainingPending,
        'milestone' => $newMilestone,
        'user_id' => $userId
    ]);
    
    // تایید تراکنش
    $db->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'تسویه حساب با موفقیت انجام شد',
        'data' => [
            'settlement_id' => $settlementId,
        'amount' => $settlementAmount,
        'user_name' => $userName,
        'settled_count' => $settleCount,
        'remaining_pending' => $remainingPending
        ]
    ]);
    
} catch (Exception $e) {
    $db->rollback();
    error_log("Settlement process error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'خطا در پردازش تسویه حساب']);
}
?>

<?php
/**
 * فایل Ajax برای دریافت اطلاعات بستانکار مشتری
 */

require_once dirname(__DIR__) . '/config.php';

// بررسی دسترسی کاربر
checkAccess();

// تنظیم هدر به JSON
header('Content-Type: application/json; charset=utf-8');

// بررسی وجود شماره تلفن
if (!isset($_GET['phone']) || empty($_GET['phone'])) {
    echo json_encode([
        'success' => false,
        'message' => 'شماره تلفن مشخص نشده است.'
    ]);
    exit;
}

// دریافت شماره تلفن
$phone = Utils::sanitize($_GET['phone']);

try {
    $db = Database::getInstance();
    
    // کوئری برای دریافت مجموع بدهی/بستانکاری مشتری
    $db->query("
        SELECT 
            SUM(total_amount - (payment_cash + payment_card + payment_check)) as total_debt
        FROM customers 
        WHERE phone = :phone
    ", ['phone' => $phone]);
    
    $result = $db->getOne();
    
    if ($result) {
        $totalDebt = (int)($result['total_debt'] ?? 0);
        $creditorAmount = $totalDebt < 0 ? abs($totalDebt) : 0; // فقط اگر بستانکار باشد
        
        echo json_encode([
            'success' => true,
            'creditor_amount' => $creditorAmount,
            'total_debt' => $totalDebt,
            'has_creditor' => $totalDebt < 0,
            'has_debt' => $totalDebt > 0
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'مشتری یافت نشد.'
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطا در دریافت اطلاعات: ' . $e->getMessage()
    ]);
}
?>

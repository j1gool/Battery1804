<?php
header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__) . '/config.php';
checkAccess();

$phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';

// اگر ورودی خالی است، نتیجه خالی برگردان
if (empty($phone)) {
    echo json_encode(['success' => true, 'customers' => []]);
    exit;
}

try {
    $db = Database::getInstance();
    
    // <<< تغییر شروع شد >>> (حذف LIMIT 1 و DISTINCT برای برگرداندن همه نتایج)
    // این کوئری آخرین اطلاعات ثبت شده برای هر مشتری مطابق با شماره تلفن را برمی‌گرداند
    $db->query("
        SELECT c1.id, c1.name, c1.phone, c1.national_id
        FROM customers c1
        WHERE c1.id IN (
            SELECT MAX(id)
            FROM customers
            WHERE phone LIKE :phone
            GROUP BY national_id
        )
        ORDER BY c1.id DESC
    ", ['phone' => '%' . $phone . '%']);
    
    $customers = $db->getAll();
    // <<< تغییر پایان یافت >>>
    
    echo json_encode([
        'success' => true,
        'customers' => $customers
    ]);
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطا در دریافت اطلاعات: ' . $e->getMessage()
    ]);
}
?>

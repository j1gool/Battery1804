<?php
/**
 * فایل Ajax برای دریافت خریدهای یک همکار
 */
require_once dirname(__DIR__) . '/config.php';

// بررسی دسترسی کاربر
checkAccess();

// بررسی درخواست Ajax
if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'شناسه همکار نامعتبر است.'
    ]);
    exit;
}

$collaboratorId = (int)$_GET['id'];

try {
    $db = Database::getInstance();
    
    // بررسی وجود همکار
    $db->query("SELECT id, name, collaborator_code FROM collaborators WHERE id = :id", ['id' => $collaboratorId]);
    $collaborator = $db->getOne();
    
    if (!$collaborator) {
        echo json_encode([
            'success' => false,
            'message' => 'همکار مورد نظر یافت نشد.'
        ]);
        exit;
    }
    
    // دریافت لیست خریدهای همکار
    $db->query("
        SELECT 
            id,
            product_name,
            price,
            purchase_date,
            created_at
        FROM purchases
        WHERE collaborator_id = :collaboratorId
        ORDER BY purchase_date DESC
    ", ['collaboratorId' => $collaboratorId]);
    
    $purchases = $db->getAll();
    
    // محاسبه مجموع مبلغ خریدها
    $totalAmount = 0;
    foreach ($purchases as &$purchase) {
        $totalAmount += $purchase['price'];
        
        // تبدیل تاریخ به فرمت جلالی
        $date = new DateTime($purchase['created_at']);
        $purchase['created_at'] = JalaliDate::toJalali($date->format('Y-m-d'));
    }
    
    echo json_encode([
        'success' => true,
        'collaborator' => $collaborator,
        'purchases' => $purchases,
        'total_amount' => $totalAmount
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطا در دریافت اطلاعات: ' . $e->getMessage()
    ]);
}
?>

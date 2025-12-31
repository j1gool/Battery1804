<?php
/**
 * AJAX Endpoint: به‌روزرسانی نام مشتری
 * این endpoint نام مشتری را در همه فاکتورهای او در دیتابیس به‌روزرسانی می‌کند
 */

// غیرفعال کردن نمایش خطاها (errors را log می‌کنیم، ولی نمایش نمی‌دهیم)
ini_set('display_errors', '0');
error_reporting(E_ALL);

// جلوگیری از هر نوع خروجی قبل از JSON
ob_start();

require_once(dirname(__DIR__) . '/config.php');

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// پاک کردن output buffer و ست کردن header
ob_end_clean();
header('Content-Type: application/json; charset=utf-8');

// بررسی دسترسی
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'دسترسی غیرمجاز'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// بررسی متد POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'متد نامعتبر'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// دریافت داده‌ها
$phone = trim($_POST['phone'] ?? '');
$newName = trim($_POST['new_name'] ?? '');

// اعتبارسنجی
if (empty($phone)) {
    echo json_encode([
        'success' => false,
        'message' => 'شماره تلفن الزامی است'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($newName)) {
    echo json_encode([
        'success' => false,
        'message' => 'نام مشتری الزامی است'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (strlen($newName) < 2) {
    echo json_encode([
        'success' => false,
        'message' => 'نام مشتری باید حداقل 2 کاراکتر باشد'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (strlen($newName) > 100) {
    echo json_encode([
        'success' => false,
        'message' => 'نام مشتری نباید بیش از 100 کاراکتر باشد'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = Database::getInstance();
    
    // بررسی وجود مشتری با این شماره تلفن
    $db->query("SELECT COUNT(*) as count FROM customers WHERE phone = :phone", ['phone' => $phone]);
    $result = $db->getOne();
    
    if (!$result || $result['count'] == 0) {
        echo json_encode([
            'success' => false,
            'message' => 'مشتری با این شماره تلفن یافت نشد'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // دریافت نام قبلی برای لاگ
    $db->query("SELECT name FROM customers WHERE phone = :phone LIMIT 1", ['phone' => $phone]);
    $oldData = $db->getOne();
    $oldName = $oldData['name'] ?? 'نامشخص';
    
    // به‌روزرسانی نام در همه فاکتورهای این مشتری
    $db->query("
        UPDATE customers 
        SET name = :new_name,
            updated_at = NOW()
        WHERE phone = :phone
    ", [
        'new_name' => $newName,
        'phone' => $phone
    ]);
    
    $updatedCount = $db->rowCount();
    
    if ($updatedCount > 0) {
        // ثبت لاگ
        Utils::logSystem(
            'customer_name_updated',
            'Customer name updated',
            [
                'phone' => $phone,
                'old_name' => $oldName,
                'new_name' => $newName,
                'updated_records' => $updatedCount,
                'updated_by' => $_SESSION['username'] ?? 'Unknown'
            ]
        );
        
        echo json_encode([
            'success' => true,
            'message' => "نام مشتری با موفقیت به‌روزرسانی شد. تعداد $updatedCount فاکتور به‌روزرسانی شد.",
            'updated_count' => $updatedCount,
            'new_name' => $newName
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'هیچ تغییری در نام مشتری انجام نشد (نام جدید با نام قبلی یکسان است)'
        ], JSON_UNESCAPED_UNICODE);
    }
    
} catch (PDOException $e) {
    // ثبت خطا
    error_log("Error updating customer name: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => 'خطا در به‌روزرسانی نام مشتری: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log("Unexpected error in update_customer_name.php: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => 'خطای غیرمنتظره: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
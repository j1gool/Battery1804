<?php
/**
 * حذف معرف
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';

// شروع session اگر شروع نشده
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// جلوگیری از نمایش خطاها
error_reporting(E_ALL);
ini_set('display_errors', 0);

$response = ['success' => false, 'message' => ''];

try {
    // بررسی احراز هویت
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'manager') {
        throw new Exception('دسترسی غیرمجاز');
    }
    
    $managerId = $_SESSION['user_id'];
    $input = json_decode(file_get_contents('php://input'), true);
    
    // دریافت CSRF token از header یا input
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf_token'] ?? '';
    
    // بررسی CSRF - اگر توکن موجود نبود، خطا نده (برای backward compatibility)
    if (!empty($csrfToken) && !Utils::validateCSRFToken($csrfToken)) {
        throw new Exception('درخواست نامعتبر - CSRF token نامعتبر');
    }
    
    $referrerId = $input['referrer_id'] ?? null;
    
    if (!$referrerId) {
        throw new Exception('شناسه معرف مشخص نشده است');
    }
    
    $db = Database::getInstance();
    
    // بررسی وجود معرف و مالکیت آن توسط منیجر فعلی
    $db->query("SELECT id, name, phone, manager_id FROM referrers WHERE id = :id", ['id' => $referrerId]);
    $referrer = $db->getOne();
    
    if (!$referrer) {
        throw new Exception('معرف یافت نشد');
    }
    
    // بررسی مالکیت
    if ($referrer['manager_id'] != $managerId) {
        throw new Exception('شما دسترسی به حذف این معرف را ندارید');
    }
    
    // بررسی اینکه آیا معرف مشتری‌هایی دارد یا نه
    $db->query("SELECT COUNT(*) as count FROM customers WHERE referrer_id = :id", ['id' => $referrerId]);
    $customerCount = $db->getOne();
    
    $hasCustomers = $customerCount['count'] > 0;
    
    // شروع تراکنش
    $db->beginTransaction();
    
    try {
        // اگر معرف مشتری داشته باشد، referrer_id مشتری‌ها را null می‌کنیم
        if ($hasCustomers) {
            $db->query("UPDATE customers SET referrer_id = NULL WHERE referrer_id = :id", ['id' => $referrerId]);
        }
        
        // حذف معرف
        $db->query("DELETE FROM referrers WHERE id = :id", ['id' => $referrerId]);

        // حذف رکورد ولت مرتبط با معرف
        $db->query("DELETE FROM user_wallets WHERE user_id = :id", ['id' => $referrerId]);
        
        $db->commit();
        
        $response['success'] = true;
        if ($hasCustomers) {
            $response['message'] = "معرف با موفقیت حذف شد (ارتباط {$customerCount['count']} مشتری با معرف قطع شد)";
        } else {
            $response['message'] = 'معرف با موفقیت حذف شد';
        }
        
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
?>


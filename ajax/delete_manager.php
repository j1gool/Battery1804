<?php
/**
 * حذف اپراتور
 */
require_once dirname(__DIR__) . '/config.php';

// شروع session اگر شروع نشده
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/Manager/services/SecurityService.php';
require_once dirname(__DIR__) . '/Manager/services/Auth.php';

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'message' => ''];

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    // بررسی دسترسی ادمین
    if (!Auth::isLoggedIn()) {
        throw new Exception('لطفا ابتدا وارد شوید.');
    }
    
    if (Auth::getCurrentRole() !== 'admin') {
        throw new Exception('دسترسی غیرمجاز.');
    }
    
    // بررسی CSRF
    if (!Utils::validateCSRFToken($input['csrf_token'] ?? '')) {
        throw new Exception('خطای امنیتی. لطفا صفحه را رفرش کنید.');
    }
    
    $managerId = $input['manager_id'] ?? null;
    
    if (!$managerId) {
        throw new Exception('شناسه اپراتور مشخص نشده است');
    }
    
    $db = Database::getInstance();
    
    // بررسی وجود اپراتور
    $db->query("SELECT id, name FROM users WHERE id = :id AND role IN ('manager', 'operator')", ['id' => $managerId]);
    $manager = $db->getOne();
    
    if (!$manager) {
        throw new Exception('اپراتور یافت نشد');
    }
    
    // بررسی اینکه آیا اپراتور معرف‌هایی دارد یا نه
    // چون جدول referrers ستون manager_id ندارد، این بررسی را حذف می‌کنیم
    // $db->query("SELECT COUNT(*) as count FROM referrers WHERE manager_id = :id", ['id' => $managerId]);
    // $referrerCount = $db->getOne();
    
    // if ($referrerCount['count'] > 0) {
    //     throw new Exception('امکان حذف اپراتور وجود ندارد زیرا دارای معرف است. ابتدا معرف‌ها را حذف کنید.');
    // }
    
    // شروع تراکنش
    $db->beginTransaction();
    
    try {
        // حذف اپراتور
        $db->query("DELETE FROM users WHERE id = :id", ['id' => $managerId]);

        // حذف رکورد ولت مرتبط با اپراتور/منیجر
        $db->query("DELETE FROM user_wallets WHERE user_id = :id", ['id' => $managerId]);
        
        // ثبت لاگ امنیتی
        try {
            if (class_exists('SecurityService')) {
                $securityService = new SecurityService();
                $securityService->logSecurityEvent(
                    'operator_deleted',
                    'users',
                    $managerId,
                    ['name' => $manager['name']],
                    null,
                    'medium',
                    'اپراتور حذف شد: ' . $manager['name']
                );
            }
        } catch (Exception $e) {
            // خطا در ثبت لاگ نباید باعث شکست عملیات شود
            if (function_exists('Utils::logSystem')) {
                Utils::logSystem('خطا در ثبت لاگ امنیتی: ' . $e->getMessage(), 'security_error');
            }
        }
        
        $db->commit();
        
        $response['success'] = true;
        $response['message'] = 'اپراتور با موفقیت حذف شد';
        
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
?>
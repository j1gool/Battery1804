<?php
/**
 * دریافت جزئیات اپراتور برای ویرایش
 */
require_once dirname(__DIR__) . '/config.php';

// شروع session اگر شروع نشده
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'manager' => null];

try {
    $managerId = intval($_GET['id'] ?? 0);
    
    if (!$managerId) {
        throw new Exception('شناسه اپراتور مشخص نشده است');
    }
    
    $db = Database::getInstance();
    
    $db->query("
        SELECT 
            id, username, name, phone, referral_code, role, created_at
        FROM users 
        WHERE id = :id AND role IN ('manager', 'operator')
    ", ['id' => $managerId]);
    
    $manager = $db->getOne();
    
    if (!$manager) {
        throw new Exception('اپراتور یافت نشد');
    }
    
    $response['success'] = true;
    $response['manager'] = $manager;
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>
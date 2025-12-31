<?php
/**
 * دریافت اطلاعات معرف و منیجر معرف مشتری
 */
require_once dirname(__DIR__) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز']);
    exit;
}

try {
    $phone = isset($_GET['phone']) ? Utils::sanitize($_GET['phone']) : '';
    
    if (empty($phone)) {
        echo json_encode(['success' => false, 'message' => 'شماره تلفن الزامی است']);
        exit;
    }
    
    $db = Database::getInstance();
    
    // دریافت اطلاعات معرف از اولین مشتری با این شماره تلفن که معرف دارد
    $db->query("
        SELECT 
            c.referrer_id,
            r.name as referrer_name,
            r.phone as referrer_phone,
            r.manager_id,
            u.name as manager_name,
            u.phone as manager_phone
        FROM customers c
        LEFT JOIN referrers r ON c.referrer_id = r.id
        LEFT JOIN users u ON r.manager_id = u.id
        WHERE c.phone = :phone AND c.referrer_id IS NOT NULL
        ORDER BY c.id DESC
        LIMIT 1
    ", ['phone' => $phone]);
    
    $result = $db->getOne();
    
    if ($result && !empty($result['referrer_id'])) {
        echo json_encode([
            'success' => true,
            'referrer' => [
                'name' => $result['referrer_name'] ?? '',
                'phone' => $result['referrer_phone'] ?? ''
            ],
            'manager' => !empty($result['manager_id']) ? [
                'name' => $result['manager_name'] ?? '',
                'phone' => $result['manager_phone'] ?? ''
            ] : null
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'referrer' => null,
            'manager' => null
        ]);
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطا در دریافت اطلاعات: ' . $e->getMessage()
    ]);
}


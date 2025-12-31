<?php
/**
 * دریافت مشتریان معرفی شده توسط یک معرف
 */
require_once dirname(__DIR__) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'customers' => []];

if (isset($_GET['referrer_id']) && is_numeric($_GET['referrer_id'])) {
    $referrerId = (int)$_GET['referrer_id'];
    
    try {
        $db = Database::getInstance();
        
        // دریافت مشتریان معرفی شده
        $db->query("
            SELECT 
                c.name,
                c.phone,
                c.purchase_date,
                c.total_amount
            FROM customers c
            WHERE c.referrer_id = :referrerId
            ORDER BY c.purchase_date DESC
        ", ['referrerId' => $referrerId]);
        
        $customers = $db->getAll();
        
        // تبدیل تاریخ‌ها به شمسی
        foreach ($customers as &$customer) {
            if ($customer['purchase_date']) {
                $date = new DateTime($customer['purchase_date']);
                $customer['purchase_date'] = JalaliDate::toJalali($date->format('Y-m-d'));
            } else {
                $customer['purchase_date'] = '-';
            }
        }
        
        $response['success'] = true;
        $response['customers'] = $customers;
        
    } catch (Exception $e) {
        $response['message'] = 'خطا در دریافت اطلاعات: ' . $e->getMessage();
    }
} else {
    $response['message'] = 'شناسه معرف نامعتبر است.';
}

echo json_encode($response);
?>

<?php
/**
 * AJAX endpoint for searching customers by phone number
 */
require_once dirname(__DIR__) . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'customers' => []];

if (isset($_GET['phone'])) {
    $phone = trim(Utils::sanitize($_GET['phone']));
    
    if (mb_strlen($phone) >= 3) {
        try {
            $db = Database::getInstance();
            
            // جستجو در مشتریان بر اساس شماره تلفن - محاسبه مجموع کل بدهی/بستانکاری
            $query = "
                SELECT 
                    MAX(name) as name, 
                    phone,
                    MAX(national_id) as national_id, 
                    MAX(birth_date) as birth_date,
                    MAX(address) as address,
                    MAX(purchase_date) as purchase_date,
                    SUM(payment_credit) as total_credit
                FROM customers 
                WHERE phone LIKE :phone 
                GROUP BY phone
                ORDER BY name ASC 
                LIMIT 10
            ";
            
            $searchValue = "%{$phone}%";
            $db->query($query, ['phone' => $searchValue]);
            $results = $db->getAll();
            
            // محاسبه مجموع کل بدهی/بستانکاری برای هر مشتری
            foreach ($results as &$customer) {
                $credit = (int)($customer['total_credit'] ?? 0);
                $customer['total_debt'] = $credit;
                $customer['debt_status'] = $credit;
            }
            
            $response['success'] = true;
            $response['customers'] = $results;
            
        } catch (Exception $e) {
            $response['message'] = 'خطا در ارتباط با پایگاه داده.';
        }
    }
}

echo json_encode($response);

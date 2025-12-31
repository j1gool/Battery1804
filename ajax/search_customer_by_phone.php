<?php
/**
 * جستجوی مشتری بر اساس شماره تلفن برای auto-complete
 */

header('Content-Type: application/json');
require_once dirname(__DIR__) . '/config.php';

// شروع session و بررسی ورود
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز']);
    exit;
}

try {
    $db = Database::getInstance();
    $response = ['success' => false, 'customers' => []];

    if (isset($_GET['phone']) && !empty($_GET['phone'])) {
        $phone = htmlspecialchars(trim($_GET['phone']), ENT_QUOTES, 'UTF-8');
        
        // جستجوی مشتریان منحصر به فرد با شماره تلفن مشابه
        $db->query("
            SELECT 
                name, phone, national_id, birth_date, address, organization_id,
                COUNT(*) as purchase_count,
                MAX(purchase_date) as last_purchase_date
            FROM customers 
            WHERE phone LIKE :phone 
            GROUP BY phone
            ORDER BY MAX(purchase_date) DESC, COUNT(*) DESC
            LIMIT 8
        ", ['phone' => '%' . $phone . '%']);

        $customers = $db->getAll();

        if ($customers) {
            foreach ($customers as &$customer) {
                // تبدیل تاریخ به جلالی
                if ($customer['birth_date']) {
                    $customer['birth_date_jalali'] = JalaliDate::toJalali($customer['birth_date'], 'd/m/Y');
                }
                if ($customer['last_purchase_date']) {
                    $customer['last_purchase_jalali'] = JalaliDate::toJalali($customer['last_purchase_date'], 'd/m/Y');
                }
                
                // فرمت شماره تلفن
                $customer['phone_formatted'] = preg_replace('/(\d{4})(\d{3})(\d{4})/', '$1-$2-$3', $customer['phone']);
            }
            
            $response = [
                'success' => true,
                'customers' => $customers,
                'count' => count($customers)
            ];
        } else {
            $response['message'] = 'مشتری با این شماره تلفن یافت نشد.';
        }
    } else {
        $response['message'] = 'شماره تلفن ارسال نشده است.';
    }

} catch (PDOException $e) {
    $response = [
        'success' => false,
        'message' => 'خطای پایگاه داده: ' . $e->getMessage()
    ];
} catch (Exception $e) {
    $response = [
        'success' => false,
        'message' => 'خطای سیستم: ' . $e->getMessage()
    ];
}

echo json_encode($response);
?>

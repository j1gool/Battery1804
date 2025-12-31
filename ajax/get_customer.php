<?php
/**
 * فایل Ajax برای دریافت اطلاعات کامل مشتری جهت ویرایش
 */

require_once dirname(__DIR__) . '/config.php';

// بررسی دسترسی کاربر
checkAccess();

// تنظیم هدر به JSON
header('Content-Type: application/json; charset=utf-8');

// بررسی وجود شناسه مشتری
if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'شناسه مشتری مشخص نشده است.'
    ]);
    exit;
}

// دریافت شناسه مشتری
$customerId = (int)$_GET['id'];

try {
    $db = Database::getInstance();
    
    // کوئری کامل با تمام فیلدهای جدول customers
    $db->query("
        SELECT 
            id, name, phone, email, address, national_id, birth_date, purchase_date, warranty_date, battery_serial,
            referrer_id, invoice_number, organization_id, products_description, new_battery_desc, used_battery_desc,
            total_amount, discount_amount, payment_method, payment_cash, payment_card, payment_check, notes,
            shipping_status, postal_code, nickname, city, province, birthday,
            api_customer_id, payment_credit, credit_due_date, credit_notes,
            check_1_amount, check_1_bank_name, check_1_branch_code, check_1_received_date, check_1_due_date, check_1_serial_number, check_1_sayadi_id, check_1_account_number,
            check_2_amount, check_2_bank_name, check_2_branch_code, check_2_received_date, check_2_due_date, check_2_serial_number, check_2_sayadi_id, check_2_account_number,
            check_3_amount, check_3_bank_name, check_3_branch_code, check_3_received_date, check_3_due_date, check_3_serial_number, check_3_sayadi_id, check_3_account_number,
            check_4_amount, check_4_bank_name, check_4_branch_code, check_4_received_date, check_4_due_date, check_4_serial_number, check_4_sayadi_id, check_4_account_number,
            check_5_amount, check_5_bank_name, check_5_branch_code, check_5_received_date, check_5_due_date, check_5_serial_number, check_5_sayadi_id, check_5_account_number,
            new_battery_ampere, new_battery_type, battery_serial_number, used_battery_ampere, used_battery_type, used_battery_received,
            referrer_name
        FROM customers
        WHERE id = :id
    ", ['id' => $customerId]);
    
    $customer = $db->getOne();
    
    if ($customer) {
        // تابع کمکی برای نمایش تاریخ
        function displayDate($date) {
            if (empty($date) || $date === '0000-00-00' || $date === null) {
                return '';
            }
            
            // بررسی اینکه آیا تاریخ قبلاً شمسی است یا میلادی
            // اگر فرمت YYYY-MM-DD است و سال آن بین 1300 تا 1500 است، احتمالاً شمسی است
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $year = (int)substr($date, 0, 4);
                if ($year >= 1300 && $year <= 1500) {
                    // تاریخ شمسی است، آن را به فرمت YYYY/MM/DD تبدیل کن
                    return str_replace('-', '/', $date);
                }
            }
            
            // اگر فرمت YYYY/MM/DD است، همان را برگردان
            if (preg_match('/^\d{4}\/\d{2}\/\d{2}$/', $date)) {
                return $date;
            }
            
            // اگر فرمت DD/MM/YYYY است، آن را به YYYY/MM/DD تبدیل کن
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $date)) {
                $parts = explode('/', $date);
                return $parts[2] . '/' . $parts[1] . '/' . $parts[0];
            }
            
            // اگر تاریخ میلادی است، تبدیل کنیم
            return JalaliDate::toJalali($date, 'Y/m/d');
        }
        
        // تبدیل تمام تاریخ‌های مرتبط به فرمت جلالی DD/MM/YYYY برای نمایش در فرم
        $customer['birth_date_jalali'] = displayDate($customer['birth_date']);
        $customer['purchase_date_jalali'] = displayDate($customer['purchase_date']);
        $customer['warranty_date_jalali'] = displayDate($customer['warranty_date']);
        $customer['credit_due_date_jalali'] = displayDate($customer['credit_due_date']);
        $customer['birthday_jalali'] = displayDate($customer['birthday']);
        $customer['used_battery_received_jalali'] = displayDate($customer['used_battery_received']);
        
        // تبدیل تاریخ‌های چک‌ها
        for ($i = 1; $i <= 5; $i++) {
            $received_key = "check_{$i}_received_date";
            $due_key = "check_{$i}_due_date";
            $customer["{$received_key}_jalali"] = displayDate($customer[$received_key]);
            $customer["{$due_key}_jalali"] = displayDate($customer[$due_key]);
        }
        
        // اگر referrer_name خالی باشد، از جدول referrers پر کنید (اختیاری)
        if (empty($customer['referrer_name']) && !empty($customer['referrer_id'])) {
            $db->query("SELECT name FROM referrers WHERE id = :rid", ['rid' => $customer['referrer_id']]);
            $ref = $db->getOne();
            if ($ref) {
                $customer['referrer_name'] = $ref['name'];
            }
        }
        
        // ارسال پاسخ موفقیت‌آمیز
        echo json_encode([
            'success' => true,
            'customer' => $customer
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'مشتری مورد نظر یافت نشد.'
        ]);
    }
} catch (PDOException $e) {
    Utils::logSystem("Error fetching customer {$customerId}: " . $e->getMessage(), 'error');
    echo json_encode([
        'success' => false,
        'message' => 'خطا در دریافت اطلاعات مشتری.'
    ]);
}
?>

<?php
header('Content-Type: application/json');
require_once dirname(__DIR__) . '/config.php';

// checkAccess(); // Good practice to enable this

try {
    $db = Database::getInstance();
    $response = ['success' => false, 'message' => 'درخواست نامعتبر.'];
} catch (Exception $e) {
    $response = ['success' => false, 'message' => 'خطا در اتصال به پایگاه داده: ' . $e->getMessage()];
    echo json_encode($response);
    exit;
}

// --- Case 1: Fetch full details by ID (for editing) ---
if (isset($_GET['id'])) {
    $customerId = (int)$_GET['id'];
    try {
        $db->query("SELECT * FROM customers WHERE id = :id", ['id' => $customerId]);
        $customer = $db->getOne();

        if ($customer) {
            // تابع کمکی برای نمایش تاریخ
            function displayDate($date) {
                if (empty($date) || $date === '0000-00-00' || $date === null) {
                    return '';
                }
                
                // بررسی اینکه آیا تاریخ قبلاً شمسی است یا میلادی
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    $year = (int)substr($date, 0, 4);
                    if ($year >= 1300 && $year <= 1500) {
                        // تاریخ شمسی است، آن را به فرمت YYYY/MM/DD تبدیل کن
                        return str_replace('-', '/', $date);
                    }
                }
                
                if (preg_match('/^\d{4}\/\d{2}\/\d{2}$/', $date)) {
                    return $date; // همان فرمت را برگردان
                }
                
                // اگر فرمت DD/MM/YYYY است، آن را به YYYY/MM/DD تبدیل کن
                if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $date)) {
                    $parts = explode('/', $date);
                    return $parts[2] . '/' . $parts[1] . '/' . $parts[0];
                }
                
                return JalaliDate::toJalali($date, 'Y/m/d');
            }
            
            // Convert dates to Jalali for the form fields
            $customer['birth_date_jalali'] = displayDate($customer['birth_date']);
            $customer['purchase_date_jalali'] = displayDate($customer['purchase_date']);
            $customer['warranty_date_jalali'] = displayDate($customer['warranty_date']);

            // Ensure price formats are clean numbers
            $customer['total_amount'] = (float)$customer['total_amount'];
            $customer['discount_amount'] = (float)$customer['discount_amount'];

            $response = ['success' => true, 'customer' => $customer];
        } else {
            $response['message'] = 'مشتری با این شناسه یافت نشد.';
        }
    } catch (PDOException $e) {
        $response['message'] = 'خطای پایگاه داده: ' . $e->getMessage();
    }
}
// --- Case 2: Fetch purchase history by National ID (for searching history) ---
elseif (isset($_GET['national_id']) && !empty($_GET['national_id'])) {
    $nationalId = htmlspecialchars(trim($_GET['national_id']), ENT_QUOTES, 'UTF-8');
    try {
        // ===== تغییر در کوئری زیر =====
        $db->query("
            SELECT 
                id, name, invoice_number, phone, national_id, address, birth_date,
                purchase_date, warranty_date, total_amount, discount_amount,
                payment_cash, payment_card, payment_check, payment_credit,
                credit_due_date, credit_notes, notes,
                new_battery_ampere, new_battery_type, battery_serial_number,
                used_battery_received, used_battery_desc,
                check_1_amount, check_1_bank_name, check_1_branch_code,
                check_1_received_date, check_1_due_date, check_1_serial_number,
                check_1_sayadi_id, check_1_account_number,
                check_2_amount, check_2_bank_name, check_2_branch_code,
                check_2_received_date, check_2_due_date, check_2_serial_number,
                check_2_sayadi_id, check_2_account_number,
                check_3_amount, check_3_bank_name, check_3_branch_code,
                check_3_received_date, check_3_due_date, check_3_serial_number,
                check_3_sayadi_id, check_3_account_number,
                check_4_amount, check_4_bank_name, check_4_branch_code,
                check_4_received_date, check_4_due_date, check_4_serial_number,
                check_4_sayadi_id, check_4_account_number,
                check_5_amount, check_5_bank_name, check_5_branch_code,
                check_5_received_date, check_5_due_date, check_5_serial_number,
                check_5_sayadi_id, check_5_account_number
            FROM customers
            WHERE national_id = :nationalId
            ORDER BY purchase_date DESC
        ", ['nationalId' => $nationalId]);
        
        $visits = $db->getAll();
        
        if ($visits) {
            // Convert dates to a user-friendly format
            foreach ($visits as &$visit) {
                $visit['purchase_date_jalali'] = JalaliDate::toJalali($visit['purchase_date']);
                $visit['warranty_date_jalali'] = JalaliDate::toJalali($visit['warranty_date']);
                $visit['credit_due_date_jalali'] = JalaliDate::toJalali($visit['credit_due_date']);
            }
            $response = [
                'success' => true,
                'visits' => $visits,
                'visit_count' => count($visits)
            ];
        } else {
            $response['message'] = 'مشتری با این کد ملی یافت نشد.';
        }
    } catch (PDOException $e) {
        $response['message'] = 'خطای پایگاه داده: ' . $e->getMessage();
    } catch (Exception $e) {
        $response['message'] = 'خطا در دریافت اطلاعات: ' . $e->getMessage();
    }
}

echo json_encode($response);

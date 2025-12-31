<?php
/**
 * ذخیره ویرایش فاکتور
 */
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/jalali_date.php';
require_once dirname(__DIR__) . '/services/AccountingInvoiceService.php';

// Set headers first
header('Content-Type: application/json; charset=utf-8');

// بررسی دسترسی
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isLoggedIn() || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'operator')) {
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز']);
    exit;
}

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'درخواست نامعتبر است.';
    echo json_encode($response);
    exit;
}

try {
    $db = Database::getInstance();
    
    // دریافت و اعتبارسنجی داده‌ها
    $customer_id = isset($_POST['customer_id']) ? (int)$_POST['customer_id'] : 0;
    
    if (!$customer_id) {
        $response['message'] = 'شناسه مشتری نامعتبر است.';
        echo json_encode($response);
        exit;
    }
    
    // دریافت مستقیم مقادیر از POST
    $name = trim($_POST['customer_name'] ?? '');
    $phone = trim($_POST['customer_phone'] ?? '');
    $national_id = trim($_POST['national_id'] ?? '');
    $total_amount = filter_var(str_replace(',', '', $_POST['total_amount'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
    $discount_amount = filter_var(str_replace(',', '', $_POST['discount_amount'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
    $discount_percent_raw = str_replace(',', '.', $_POST['discount_percent'] ?? '');
    $discount_percent = is_numeric($discount_percent_raw) ? (float)$discount_percent_raw : 0.0;
    if ($discount_percent > 0) {
        if ($discount_percent > 100) {
            $discount_percent = 100;
        }
        $discount_amount = (int)round($total_amount * ($discount_percent / 100));
    }
    if ($discount_amount > $total_amount) {
        $discount_amount = $total_amount;
    }
    $notes = trim($_POST['notes'] ?? '');
    
    // فیلدهای باطری
    $new_battery_type = trim($_POST['new_battery_type'] ?? '');
    $new_battery_ampere = trim($_POST['new_battery_ampere'] ?? '');
    $battery_serial_number = trim($_POST['battery_serial_number'] ?? '');
    $used_battery_received = isset($_POST['used_battery_received']) ? (int)$_POST['used_battery_received'] : 0;
    $used_battery_type = trim($_POST['used_battery_type'] ?? '');
    $used_battery_ampere_input = trim($_POST['used_battery_ampere'] ?? '');
    if ($used_battery_received === 0 || $used_battery_ampere_input === '') {
        $used_battery_ampere = null;
    } else {
        $used_battery_ampere = (int)preg_replace('/[^0-9]/', '', $used_battery_ampere_input);
    }
    $used_battery_desc = trim($_POST['used_battery_desc'] ?? '');
    
    // نحوه پرداخت
    $payment_method = trim($_POST['payment_method'] ?? '');
    
    // مبالغ پرداخت
    $payment_cash = filter_var(str_replace(',', '', $_POST['payment_cash'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
    $payment_card = filter_var(str_replace(',', '', $_POST['payment_card'] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
    
    // اطلاعات چک‌ها
    $check_total = 0;
    $check_data = [];
    for ($i = 1; $i <= 5; $i++) {
        $amount = filter_var(str_replace(',', '', $_POST["check_{$i}_amount"] ?? 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
        $check_total += $amount;
        
        $check_data["check_{$i}_amount"] = $amount;
        $check_data["check_{$i}_bank_name"] = trim($_POST["check_{$i}_bank_name"] ?? '');
        $check_data["check_{$i}_serial_number"] = trim($_POST["check_{$i}_serial_number"] ?? '');
        
        // تاریخ‌های چک - normalize format (convert dashes to slashes for Jalali dates)
        $received_date = trim($_POST["check_{$i}_received_date"] ?? '');
        $due_date = trim($_POST["check_{$i}_due_date"] ?? '');
        
        // Normalize date format: if it has dashes and year is Jalali (1300-1500), convert to slashes
        if (!empty($received_date) && preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $received_date, $matches)) {
            $year = (int)$matches[1];
            if ($year >= 1300 && $year <= 1500) {
                $received_date = $matches[1] . '/' . str_pad($matches[2], 2, '0', STR_PAD_LEFT) . '/' . str_pad($matches[3], 2, '0', STR_PAD_LEFT);
            }
        }
        
        if (!empty($due_date) && preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $due_date, $matches)) {
            $year = (int)$matches[1];
            if ($year >= 1300 && $year <= 1500) {
                $due_date = $matches[1] . '/' . str_pad($matches[2], 2, '0', STR_PAD_LEFT) . '/' . str_pad($matches[3], 2, '0', STR_PAD_LEFT);
            }
        }
        
        $check_data["check_{$i}_received_date"] = (empty($received_date) || $received_date === '0000-00-00' || $received_date === '0000-00-00 00:00:00') ? null : $received_date;
        $check_data["check_{$i}_due_date"] = (empty($due_date) || $due_date === '0000-00-00' || $due_date === '0000-00-00 00:00:00') ? null : $due_date;
    }
    
    // تاریخ‌ها - ذخیره به صورت شمسی (همانند admin/invoice_edit.php)
    // Normalize date format: convert dashes to slashes for Jalali dates (YYYY-MM-DD -> YYYY/MM/DD)
    $warranty_date_input = trim($_POST['warranty_date'] ?? '');
    $birth_date_input = trim($_POST['birth_date'] ?? '');
    
    // Normalize date format: if it has dashes and year is Jalali (1300-1500), convert to slashes
    if (!empty($warranty_date_input) && preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $warranty_date_input, $matches)) {
        $year = (int)$matches[1];
        if ($year >= 1300 && $year <= 1500) {
            $warranty_date_input = $matches[1] . '/' . str_pad($matches[2], 2, '0', STR_PAD_LEFT) . '/' . str_pad($matches[3], 2, '0', STR_PAD_LEFT);
        }
    }
    
    if (!empty($birth_date_input) && preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $birth_date_input, $matches)) {
        $year = (int)$matches[1];
        if ($year >= 1300 && $year <= 1500) {
            $birth_date_input = $matches[1] . '/' . str_pad($matches[2], 2, '0', STR_PAD_LEFT) . '/' . str_pad($matches[3], 2, '0', STR_PAD_LEFT);
        }
    }
    
    $warranty_date_raw = (empty($warranty_date_input) || $warranty_date_input === '0000-00-00' || $warranty_date_input === '0000-00-00 00:00:00') ? null : $warranty_date_input;
    $birth_date_raw = (empty($birth_date_input) || $birth_date_input === '0000-00-00' || $birth_date_input === '0000-00-00 00:00:00') ? null : $birth_date_input;
    
    // تاریخ‌های چک - ذخیره به صورت شمسی (بدون تبدیل)
    // Note: Dates are stored in Jalali format in the database, same as admin/invoice_edit.php
    
    // اعتبارسنجی
    if (empty($name) || empty($phone)) {
        $response['message'] = 'نام و شماره تلفن الزامی است';
        echo json_encode($response);
        exit;
    } elseif ($total_amount < 0) {
        $response['message'] = 'مبلغ کل نمی‌تواند منفی باشد';
        echo json_encode($response);
        exit;
    } elseif ($discount_amount < 0) {
        $response['message'] = 'مبلغ تخفیف نمی‌تواند منفی باشد';
        echo json_encode($response);
        exit;
    } elseif ($discount_amount > $total_amount) {
        $response['message'] = 'مبلغ تخفیف نمی‌تواند بیشتر از مبلغ کل باشد';
        echo json_encode($response);
        exit;
    }
    
    // محاسبه پرداخت نسیه
    $final_amount = $total_amount - $discount_amount;
    $total_paid = $payment_cash + $payment_card + $check_total;
    $payment_credit = max(0, $final_amount - $total_paid);
    
    // آماده‌سازی پارامترهای چک‌ها
    $check_params = [];
    for ($i = 1; $i <= 5; $i++) {
        $check_params["check_{$i}_amount"] = $check_data["check_{$i}_amount"];
        $check_params["check_{$i}_bank_name"] = $check_data["check_{$i}_bank_name"];
        $check_params["check_{$i}_serial_number"] = $check_data["check_{$i}_serial_number"];
        $check_params["check_{$i}_received_date"] = $check_data["check_{$i}_received_date"];
        $check_params["check_{$i}_due_date"] = $check_data["check_{$i}_due_date"];
    }
    
    // بروزرسانی اطلاعات
    $db->query("
        UPDATE customers 
        SET 
            name = :name,
            phone = :phone,
            national_id = :national_id,
            total_amount = :total_amount,
            discount_amount = :discount_amount,
            notes = :notes,
            new_battery_type = :new_battery_type,
            new_battery_ampere = :new_battery_ampere,
            battery_serial_number = :battery_serial_number,
            used_battery_received = :used_battery_received,
            used_battery_type = :used_battery_type,
            used_battery_ampere = :used_battery_ampere,
            used_battery_desc = :used_battery_desc,
            payment_method = :payment_method,
            payment_cash = :payment_cash,
            payment_card = :payment_card,
            payment_check = :payment_check,
            payment_credit = :payment_credit,
            warranty_date = :warranty_date,
            birth_date = :birth_date,
            check_1_amount = :check_1_amount,
            check_1_bank_name = :check_1_bank_name,
            check_1_serial_number = :check_1_serial_number,
            check_1_received_date = :check_1_received_date,
            check_1_due_date = :check_1_due_date,
            check_2_amount = :check_2_amount,
            check_2_bank_name = :check_2_bank_name,
            check_2_serial_number = :check_2_serial_number,
            check_2_received_date = :check_2_received_date,
            check_2_due_date = :check_2_due_date,
            check_3_amount = :check_3_amount,
            check_3_bank_name = :check_3_bank_name,
            check_3_serial_number = :check_3_serial_number,
            check_3_received_date = :check_3_received_date,
            check_3_due_date = :check_3_due_date,
            check_4_amount = :check_4_amount,
            check_4_bank_name = :check_4_bank_name,
            check_4_serial_number = :check_4_serial_number,
            check_4_received_date = :check_4_received_date,
            check_4_due_date = :check_4_due_date,
            check_5_amount = :check_5_amount,
            check_5_bank_name = :check_5_bank_name,
            check_5_serial_number = :check_5_serial_number,
            check_5_received_date = :check_5_received_date,
            check_5_due_date = :check_5_due_date,
            updated_at = NOW()
        WHERE id = :id
    ", array_merge([
        'name' => $name,
        'phone' => $phone,
        'national_id' => $national_id,
        'total_amount' => $total_amount,
        'discount_amount' => $discount_amount,
        'notes' => $notes,
        'new_battery_type' => $new_battery_type,
        'new_battery_ampere' => $new_battery_ampere,
        'battery_serial_number' => $battery_serial_number,
        'used_battery_received' => $used_battery_received,
        'used_battery_type' => $used_battery_type,
        'used_battery_ampere' => $used_battery_ampere,
        'used_battery_desc' => $used_battery_desc,
        'payment_method' => $payment_method,
        'payment_cash' => $payment_cash,
        'payment_card' => $payment_card,
        'payment_check' => $check_total,
        'payment_credit' => $payment_credit,
        'warranty_date' => $warranty_date_raw,
        'birth_date' => $birth_date_raw,
        'id' => $customer_id
    ], $check_params));
    
    if ($db->rowCount() > 0) {
        try {
            $accountingService = new AccountingInvoiceService();
            $accountingService->syncFromCustomer($customer_id);
        } catch (Throwable $syncError) {
            Utils::logSystem('Accounting sync failed (edit): ' . $syncError->getMessage(), 'warning');
        }

        $response['success'] = true;
        $response['message'] = 'فاکتور با موفقیت بروزرسانی شد';
        // Note: Cache is disabled in Peik-1804 customer panel, so no need to clear cache
        // Customers will always see fresh data when they check their warranty
    } else {
        $response['message'] = 'هیچ تغییری اعمال نشد';
    }
    
} catch (Exception $e) {
    $errorMessage = 'خطا در بروزرسانی فاکتور: ' . $e->getMessage();
    $response['message'] = $errorMessage;
    $response['error_details'] = [
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString()
    ];
    Utils::logSystem("Invoice edit save error: " . $e->getMessage() . " | File: " . $e->getFile() . " | Line: " . $e->getLine(), 'error');
    error_log("Invoice edit save error: " . $e->getMessage() . "\n" . $e->getTraceAsString());
}

// Always return JSON, even on error
echo json_encode($response);
?>


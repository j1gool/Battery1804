<?php
/**
 * سیستم مدیریت فاکتور - نسخه جدید و مرتب
 * شامل تمام فیلدهای مورد نیاز برای ثبت فاکتور
 */

require_once 'config.php';
require_once 'Manager/includes/sidebar.php';
require_once __DIR__ . '/services/AccountingInvoiceService.php';
require_once __DIR__ . '/services/CustomerItemService.php';

// تابع تبدیل تاریخ شمسی به فرمت استاندارد
function toStandardJalaliFormat($dateStr)
{
    if (empty($dateStr)) return null;
    // This function expects DD/MM/YYYY and converts it to YYYY/MM/DD for backend processing
    $parts = explode('/', $dateStr);
    if (count($parts) === 3) {
         if (strlen($parts[0]) <= 2) { // DD/MM/YYYY
            return $parts[2] . '/' . $parts[1] . '/' . $parts[0];
         } else { // YYYY/MM/DD
            return $dateStr;
         }
    }
    return $dateStr; // Return as is if format is not recognized
}

// شروع session برای CSRF token
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی ورود کاربر
if (!isset($_SESSION['user_id'])) {
    redirect('login.php');
}

// بررسی رول کاربر - منیجرها نباید به این صفحه دسترسی داشته باشند
if ($_SESSION['role'] === 'manager') {
    redirect('Manager/manager/commission.php');
}

$db = Database::getInstance();
$alert = '';

// ==================== توابع کمکی ====================

function generateInvoiceNumber($db) {
    $db->query("SELECT MAX(CAST(invoice_number AS UNSIGNED)) as last_num FROM customers WHERE invoice_number REGEXP '^[0-9]+$'");
    $result = $db->getOne();
    $lastInvoiceNum = ($result && isset($result['last_num'])) ? $result['last_num'] : 0;
    $nextNum = $lastInvoiceNum + 1;
    
    if ($nextNum < 100) {
        return str_pad($nextNum, 2, '0', STR_PAD_LEFT);
    } else {
        return '0' . $nextNum;
    }
}

function buildInvoiceParams($post) {
    $params = [
        // اطلاعات مشتری
        'name' => Utils::sanitize(isset($post['name']) ? $post['name'] : ''),
        'phone' => Utils::sanitize(isset($post['phone']) ? $post['phone'] : ''),
        'nationalId' => Utils::sanitize(isset($post['national_id']) ? $post['national_id'] : null),
        'birthDate' => empty($post['birth_date']) ? null : toStandardJalaliFormat(Utils::sanitize($post['birth_date'])),
        'address' => Utils::sanitize(isset($post['address']) ? $post['address'] : null),
        'carType' => Utils::sanitize(isset($post['car_type']) ? $post['car_type'] : null),
        
        // اطلاعات فاکتور
        'invoiceNumber' => Utils::sanitize(isset($post['invoice_number']) ? $post['invoice_number'] : null),
        'purchaseDate' => toStandardJalaliFormat(Utils::sanitize($post['purchase_date'])),
        'warrantyDate' => null, // Warranty dates are now stored per product item in customer_items table
        
        // اطلاعات باطری نو
        'new_battery_ampere' => Utils::sanitize(isset($post['new_battery_ampere']) ? $post['new_battery_ampere'] : null),
        'new_battery_type' => Utils::sanitize(isset($post['new_battery_type']) ? $post['new_battery_type'] : null),
        'battery_serial_number' => Utils::sanitize(isset($post['battery_serial_number']) ? $post['battery_serial_number'] : null),
        
        // اطلاعات باطری فرسوده
        'used_battery_ampere' => Utils::sanitize(isset($post['used_battery_ampere']) ? $post['used_battery_ampere'] : null),
        'used_battery_type' => Utils::sanitize(isset($post['used_battery_type']) ? $post['used_battery_type'] : null),
        'used_battery_desc' => Utils::sanitize(isset($post['used_battery_desc']) ? $post['used_battery_desc'] : null),
        'used_battery_received' => isset($post['used_battery_received']) && $post['used_battery_received'] == '1' ? 1 : 0,
        
        // اطلاعات پرداخت
        'total_amount' => filter_var(str_replace(',', '', isset($post['total_amount']) ? $post['total_amount'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
        'discount_amount' => filter_var(str_replace(',', '', isset($post['discount_amount']) ? $post['discount_amount'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
        'payment_cash' => filter_var(str_replace(',', '', isset($post['payment_cash']) ? $post['payment_cash'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
        'payment_card' => filter_var(str_replace(',', '', isset($post['payment_card']) ? $post['payment_card'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
        
        // اطلاعات معرف
        'referrerId' => !empty($post['referrer_id']) ? (int)$post['referrer_id'] : null,
        'referrerName' => Utils::sanitize(isset($post['referrer_info']) ? $post['referrer_info'] : null),
        'organizationId' => (isset($post['organization_id']) && !empty($post['organization_id'])) ? (int)$post['organization_id'] : null,
        
        // یادداشت‌ها
        'notes' => Utils::sanitize(isset($post['notes']) ? $post['notes'] : null),
    ];

    $discountPercentInput = isset($post['discount_percent']) ? str_replace(',', '.', $post['discount_percent']) : '';
    $discountPercent = is_numeric($discountPercentInput) ? (float)$discountPercentInput : 0.0;
    if ($discountPercent > 0) {
        if ($discountPercent > 100) {
            $discountPercent = 100;
        }
        $params['discount_amount'] = (int)round($params['total_amount'] * ($discountPercent / 100));
    }
    if ($params['discount_amount'] > $params['total_amount']) {
        $params['discount_amount'] = $params['total_amount'];
    }

    // چک‌ها
    $totalCheckPayment = 0;
    for ($i = 1; $i <= 5; $i++) {
        $checkAmount = filter_var(str_replace(',', '', isset($post["check_{$i}_amount"]) ? $post["check_{$i}_amount"] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0;
        $totalCheckPayment += $checkAmount;
        $params["check_{$i}_amount"] = $checkAmount;
        $params["check_{$i}_bank_name"] = Utils::sanitize(isset($post["check_{$i}_bank_name"]) ? $post["check_{$i}_bank_name"] : null);
        $params["check_{$i}_branch_code"] = Utils::sanitize(isset($post["check_{$i}_branch_code"]) ? $post["check_{$i}_branch_code"] : null);
        $params["check_{$i}_received_date"] = empty($post["check_{$i}_received_date"]) ? null : toStandardJalaliFormat(Utils::sanitize($post["check_{$i}_received_date"]));
        $params["check_{$i}_due_date"] = empty($post["check_{$i}_due_date"]) ? null : toStandardJalaliFormat(Utils::sanitize($post["check_{$i}_due_date"]));
        $params["check_{$i}_serial_number"] = Utils::sanitize(isset($post["check_{$i}_serial_number"]) ? $post["check_{$i}_serial_number"] : null);
        $params["check_{$i}_sayadi_id"] = Utils::sanitize(isset($post["check_{$i}_sayadi_id"]) ? $post["check_{$i}_sayadi_id"] : null);
        $params["check_{$i}_account_number"] = Utils::sanitize(isset($post["check_{$i}_account_number"]) ? $post["check_{$i}_account_number"] : null);
    }
    $params['payment_check'] = $totalCheckPayment;

    // محاسبه اعتبار
    $final_amount = $params['total_amount'] - $params['discount_amount'];
    $total_paid = $params['payment_cash'] + $params['payment_card'] + $params['payment_check'];
    $params['payment_credit'] = max(0, $final_amount - $total_paid);
    
    // اعتبار
    $params['credit_due_date'] = empty($post['credit_due_date']) ? null : toStandardJalaliFormat(Utils::sanitize($post['credit_due_date']));
    $params['credit_notes'] = Utils::sanitize(isset($post['credit_notes']) ? $post['credit_notes'] : null);

    return $params;
}

// ==================== عملیات ثبت فاکتور ====================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_invoice'])) {
    $name = Utils::sanitize(isset($_POST['name']) ? $_POST['name'] : '');
    $phone = Utils::sanitize(isset($_POST['phone']) ? $_POST['phone'] : '');
    $nationalId = Utils::sanitize(isset($_POST['national_id']) ? $_POST['national_id'] : '');
    
    
    // اعتبارسنجی ورودی‌ها
    $validationErrors = [];
    
    if (empty($name)) {
        $validationErrors[] = 'نام و نام خانوادگی الزامی است.';
    }
    
    if (empty($phone)) {
        $validationErrors[] = 'شماره تماس الزامی است.';
    } elseif (!Utils::validatePhone($phone)) {
        $validationErrors[] = 'شماره تماس باید با 09 شروع شده و 11 رقم باشد.';
    }
    
    // validation برای فیلدهای باطری نو
    $newBatteryAmpere = Utils::sanitize(isset($_POST['new_battery_ampere']) ? $_POST['new_battery_ampere'] : '');
    $newBatteryType = Utils::sanitize(isset($_POST['new_battery_type']) ? $_POST['new_battery_type'] : '');
    
    // بررسی items (برای پشتیبانی از چند باطری)
    $rawItems = $_POST['items'] ?? [];
    if (!is_array($rawItems)) {
        $rawItems = [];
    }
    
    // اگر items وجود دارد، از آن استفاده می‌کنیم، در غیر این صورت از فیلدهای قدیمی
    if (empty($rawItems)) {
        if (empty($newBatteryAmpere) || trim($newBatteryAmpere) === '') {
            $validationErrors[] = 'آمپر باطری نو الزامی است.';
        }
        
        if (empty($newBatteryType) || trim($newBatteryType) === '') {
            $validationErrors[] = 'نوع باطری نو الزامی است.';
        }
    }
    
    // validation برای باطری فرسوده (همه فیلدها اختیاری هستند)
    // if (isset($_POST['used_battery_received']) && $_POST['used_battery_received'] == '1') {
    //     if (empty($params['used_battery_ampere']) || trim($params['used_battery_ampere']) === '') {
    //         $validationErrors[] = 'آمپر باطری فرسوده الزامی است.';
    //     }
    //     if (empty($params['used_battery_type']) || trim($params['used_battery_type']) === '') {
    //         $validationErrors[] = 'نوع باطری فرسوده الزامی است.';
    //     }
    // }
    
    if (!empty($nationalId) && !Utils::validateNationalId($nationalId)) {
        $validationErrors[] = 'کد ملی وارد شده معتبر نیست.';
    }
    
    if (!empty($validationErrors)) {
        Utils::logSystem("Validation errors: " . implode(', ', $validationErrors), 'warning');
        $alert = Utils::createAlert(implode('<br>', $validationErrors), 'danger');
    } else {
        Utils::logSystem("Starting invoice registration process", 'info');
        
        // ساخت پارامترها مستقیماً از $_POST
        $params = buildInvoiceParams($_POST);
        
        // آماده‌سازی items و used_batteries برای ذخیره در جداول مربوطه
        $itemService = new CustomerItemService();
        $rawItems = $_POST['items'] ?? [];
        if (!is_array($rawItems)) {
            $rawItems = [];
        }
        
        // اگر items وجود ندارد، از فیلدهای قدیمی یک item بساز
        if (empty($rawItems)) {
            $rawItems = [[
                'item_name' => $params['new_battery_type'] ?? '',
                'ampere' => $params['new_battery_ampere'] ?? '',
                'serial_number' => $params['battery_serial_number'] ?? null,
                'price' => $params['total_amount'] ?? 0,
                'quantity' => 1,
            ]];
        }
        
        $normalizedItems = $itemService->normalizeItems($rawItems);
        
        $rawUsedBatteries = $_POST['used_batteries'] ?? [];
        if (!is_array($rawUsedBatteries)) {
            $rawUsedBatteries = [];
        }
        $normalizedUsedBatteries = $itemService->normalizeUsedBatteries($rawUsedBatteries);
        
        // محاسبه تعداد کل محصولات (برای به‌روزرسانی total_referrals)
        $totalProductCount = 0;
        foreach ($normalizedItems as $item) {
            $totalProductCount += max(1, (int)($item['quantity'] ?? 1));
        }
        
        // دریافت اطلاعات معرف قبل از تراکنش (برای کاهش کوئری‌های داخل تراکنش)
        $referrerInfo = null;
        if (!empty($params['referrerId'])) {
            $db->query("SELECT name, phone FROM referrers WHERE id = :referrerId", ['referrerId' => $params['referrerId']]);
            $referrerInfo = $db->getOne();
        }
        
        $db->beginTransaction();
        try {
            // ثبت فاکتور
            $db->query("
                INSERT INTO customers (name, phone, national_id, birth_date, address, car_type, purchase_date, warranty_date, referrer_id, referrer_name, organization_id, invoice_number, new_battery_ampere, new_battery_type, battery_serial_number, used_battery_ampere, used_battery_type, used_battery_desc, used_battery_received, total_amount, discount_amount, payment_cash, payment_card, payment_check, notes, payment_credit, credit_due_date, credit_notes, check_1_amount, check_1_bank_name, check_1_branch_code, check_1_received_date, check_1_due_date, check_1_serial_number, check_1_sayadi_id, check_1_account_number, check_2_amount, check_2_bank_name, check_2_branch_code, check_2_received_date, check_2_due_date, check_2_serial_number, check_2_sayadi_id, check_2_account_number, check_3_amount, check_3_bank_name, check_3_branch_code, check_3_received_date, check_3_due_date, check_3_serial_number, check_3_sayadi_id, check_3_account_number, check_4_amount, check_4_bank_name, check_4_branch_code, check_4_received_date, check_4_due_date, check_4_serial_number, check_4_sayadi_id, check_4_account_number, check_5_amount, check_5_bank_name, check_5_branch_code, check_5_received_date, check_5_due_date, check_5_serial_number, check_5_sayadi_id, check_5_account_number) 
                VALUES (:name, :phone, :nationalId, :birthDate, :address, :carType, :purchaseDate, :warrantyDate, :referrerId, :referrerName, :organizationId, :invoiceNumber, :new_battery_ampere, :new_battery_type, :battery_serial_number, :used_battery_ampere, :used_battery_type, :used_battery_desc, :used_battery_received, :total_amount, :discount_amount, :payment_cash, :payment_card, :payment_check, :notes, :payment_credit, :credit_due_date, :credit_notes, :check_1_amount, :check_1_bank_name, :check_1_branch_code, :check_1_received_date, :check_1_due_date, :check_1_serial_number, :check_1_sayadi_id, :check_1_account_number, :check_2_amount, :check_2_bank_name, :check_2_branch_code, :check_2_received_date, :check_2_due_date, :check_2_serial_number, :check_2_sayadi_id, :check_2_account_number, :check_3_amount, :check_3_bank_name, :check_3_branch_code, :check_3_received_date, :check_3_due_date, :check_3_serial_number, :check_3_sayadi_id, :check_3_account_number, :check_4_amount, :check_4_bank_name, :check_4_branch_code, :check_4_received_date, :check_4_due_date, :check_4_serial_number, :check_4_sayadi_id, :check_4_account_number, :check_5_amount, :check_5_bank_name, :check_5_branch_code, :check_5_received_date, :check_5_due_date, :check_5_serial_number, :check_5_sayadi_id, :check_5_account_number)
            ", $params);
            
            $lastCustomerId = $db->lastInsertId();
            
            // ذخیره باطری‌ها در جداول customer_items و customer_used_batteries
            $itemService->saveItems($lastCustomerId, $normalizedItems, true);
            $itemService->saveUsedBatteries($lastCustomerId, $normalizedUsedBatteries, true);

            // به‌روزرسانی وضعیت مالی مشتری اگر تسویه شده باشد (بهینه: بدون SELECT اضافی)
            if (isset($_POST['financial_settlement']) && $_POST['financial_settlement'] == '1') {
                $db->query("
                    UPDATE customers 
                    SET payment_credit = 0, credit_due_date = NULL, 
                        credit_notes = CONCAT(COALESCE(credit_notes, ''), '\nتسویه شده در تاریخ: ', NOW())
                    WHERE phone = :phone AND id != :currentId
                ", [
                    'phone' => $params['phone'],
                    'currentId' => $lastCustomerId
                ]);
            }

            // به‌روزرسانی تعداد معرفی‌های معرف (به تعداد محصولات خریداری شده)
            if (!empty($params['referrerId']) && $totalProductCount > 0) {
                $db->query(
                    "UPDATE referrers 
                     SET total_referrals = total_referrals + :productCount, updated_at = NOW()
                     WHERE id = :referrerId",
                    [
                        'productCount' => $totalProductCount,
                        'referrerId' => $params['referrerId']
                    ]
                );
            }

            // Commit تراکنش - همه عملیات مهم انجام شد
            $db->commit();
            
            // عملیات غیرضروری بعد از commit (برای سرعت بیشتر)
            // 1. همگام‌سازی با سیستم حسابداری
            try {
                $accountingService = new AccountingInvoiceService();
                $accountingService->syncFromCustomer($lastCustomerId);
                Utils::logSystem("Accounting sync successful for customer ID: {$lastCustomerId}", 'info');
            } catch (Throwable $syncError) {
                Utils::logSystem('Accounting sync failed for customer ID ' . $lastCustomerId . ': ' . $syncError->getMessage(), 'error');
                Utils::logSystem('Accounting sync stack trace: ' . $syncError->getTraceAsString(), 'error');
            }

            // 2. ارسال پیامک‌ها (بعد از commit - غیرمسدودکننده)
            try {
                require_once __DIR__ . '/includes/SMSHelper.php';
                $smsHelper = new SMSHelper();
                
                // ارسال پیامک به مشتری
                if ($smsHelper->isEnabled() && !empty($params['phone'])) {
                    $smsResult = $smsHelper->sendPurchaseCongratulation($params['name'], $params['phone']);
                    if (isset($smsResult['error'])) {
                        Utils::logSystem("خطا در ارسال پیامک تبریک خرید: " . $smsResult['error'], 'sms_error');
                    } else {
                        Utils::logSystem("پیامک تبریک خرید ارسال شد: " . $params['phone'], 'sms_success');
                    }
                }
                
                // ارسال پیامک به معرف (اگر اطلاعات از قبل دریافت شده باشد)
                if ($referrerInfo && !empty($referrerInfo['phone'])) {
                    $smsResult = $smsHelper->sendNewReferralPoints($referrerInfo['name'], $referrerInfo['phone']);
                    if (isset($smsResult['error'])) {
                        Utils::logSystem("خطا در ارسال پیامک به معرف: " . $smsResult['error'], 'sms_error');
                    } else {
                        Utils::logSystem("پیامک به معرف ارسال شد: " . $referrerInfo['phone'], 'sms_success');
                    }
                }
            } catch (Exception $smsError) {
                Utils::logSystem("خطا در ارسال پیامک: " . $smsError->getMessage(), 'sms_error');
            }
            Utils::logSystem("Invoice successfully registered with ID: " . $lastCustomerId, 'info');
            
            $alert = Utils::createAlert("✅ فاکتور با موفقیت ثبت شد. شماره فاکتور: {$params['invoiceNumber']}", 'success');
            
            redirect('dashboard.php');

        } catch (PDOException $e) {
            $db->rollback();
            Utils::logSystem("Database error on adding invoice: " . $e->getMessage(), 'error', isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null);
            Utils::logSystem("Stack trace: " . $e->getTraceAsString(), 'error', isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null);
            $alert = Utils::createAlert('خطا در ثبت اطلاعات در پایگاه داده. جزئیات خطا برای بررسی بیشتر ثبت شد. خطا: ' . $e->getMessage(), 'danger');
        }
    }
}

// ==================== دریافت داده‌ها ====================

// دریافت سازمان‌ها
try {
    $db->query("SELECT id, name FROM organizations ORDER BY name ASC");
    $organizations = $db->getAll();
} catch (PDOException $e) {
    $organizations = [];
    $alert .= Utils::createAlert('⚠️ جدول ارگان‌ها یافت نشد.', 'warning');
}

// تولید شماره فاکتور جدید
$newInvoiceNumber = generateInvoiceNumber($db);

// تولید CSRF token
$csrfToken = Utils::generateCSRFToken();
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ثبت فاکتور جدید - سیستم مدیریت باتری 1804</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <link href="css/style.css" rel="stylesheet">
    <link href="css/sidebar-styles.css" rel="stylesheet">
    <link href="css/space-optimization.css" rel="stylesheet">
    <link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/npm/toastify-js/src/toastify.min.css">
    <style>
        .form-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid #e9ecef;
        }
        .form-section h5 {
            color: #495057;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #007bff;
        }
        .product-row,
        .used-battery-row {
            border: 1px dashed #ced4da;
            border-radius: 12px;
            padding: 15px;
            background: #fff;
            position: relative;
        }
        .product-row .remove-product,
        .used-battery-row .remove-used-battery {
            position: absolute;
            top: 10px;
            left: 10px;
        }
        .product-row h6,
        .used-battery-row h6 {
            font-size: 1rem;
        }
        #product-items-container > .product-row:not(:last-child),
        #used-battery-container > .used-battery-row:not(:last-child) {
            margin-bottom: 15px;
        }
        .required-field::after {
            content: " *";
            color: #dc3545;
        }
        .invoice-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
            text-align: center;
        }
        .invoice-header h1 {
            margin: 0;
            font-size: 2.5rem;
            font-weight: bold;
        }
        .invoice-header p {
            margin: 10px 0 0 0;
            opacity: 0.9;
        }
        .payment-summary {
            background: #e8f5e8;
            border: 1px solid #28a745;
            border-radius: 8px;
            padding: 15px;
            margin: 15px 0;
        }
        .check-section {
            background: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 8px;
            padding: 15px;
            margin: 10px 0;
        }
        .payment-methods {
            margin-top: 20px;
        }
        .payment-method-btn {
            height: 80px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            border: 2px solid #dee2e6;
            border-radius: 12px;
            transition: all 0.3s ease;
            background: white;
        }
        .payment-method-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        .payment-method-btn.active {
            border-color: #007bff;
            background: #e3f2fd;
            box-shadow: 0 4px 12px rgba(0,123,255,0.3);
        }
        .payment-icon {
            font-size: 24px;
            margin-bottom: 8px;
        }
        .payment-label {
            font-weight: 600;
            font-size: 14px;
        }
        .payment-details {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 20px;
            margin-top: 15px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        #payment-details-container {
            background: #ffffff;
            border: 1px solid #e9ecef;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .suggestions-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            z-index: 1000;
            max-height: 200px;
            overflow-y: auto;
        }
        .suggestion-item {
            padding: 12px 15px;
            cursor: pointer;
            border-bottom: 1px solid #f8f9fa;
            transition: background-color 0.2s ease;
        }
        .suggestion-item:hover {
            background-color: #f8f9fa;
        }
        .suggestion-item:last-child {
            border-bottom: none;
        }
        .suggestion-item .text-muted {
            font-size: 0.9em;
            margin-top: 4px;
        }
        .suggestion-item i {
            margin-left: 5px;
        }
        
        /* استایل برای پیام‌های بازخورد کد ملی */
        .national-id-feedback {
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }
        
        .national-id-feedback.valid-feedback {
            color: #198754;
            display: block !important;
        }
        
        .national-id-feedback.invalid-feedback {
            color: #dc3545;
            display: block !important;
        }
        
        .form-control.is-valid {
            border-color: #198754;
            box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.25);
        }
        
        .form-control.is-invalid {
            border-color: #dc3545;
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
        }
    </style>
</head>
<body>
    <div class="layout-wrapper">
        <?php renderSidebar('invoice_new'); ?>

        <main class="main-content">
            <header class="topbar">
                <h1 class="page-title">ثبت فاکتور جدید</h1>
                <div class="user-profile"><span><?php echo htmlspecialchars(isset($_SESSION['name']) ? $_SESSION['name'] : ''); ?></span><i class="fa-solid fa-user-circle"></i></div>
            </header>
            <div class="content-wrapper">

                <?php echo $alert; ?>

                <!-- Invoice Header -->
                <div class="invoice-header">
                    <h1><i class="fa-solid fa-file-invoice me-3"></i>ثبت فاکتور جدید</h1>
                    <p>شماره فاکتور: <?php echo $newInvoiceNumber; ?></p>
                </div>

                <!-- Invoice Form -->
                <form method="POST" action="invoice_new.php" id="invoice-customer-form">
                    <input type="hidden" name="settlement_adjustment" id="settlement_adjustment" value="0">
                    <input type="hidden" name="add_invoice" value="1">
                    <input type="hidden" name="invoice_number" value="<?php echo $newInvoiceNumber; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                    <!-- ۱. اطلاعات مشتری -->
                    <div class="form-section">
                        <h5><i class="fa-solid fa-user me-2"></i>۱. اطلاعات مشتری</h5>
                        <div class="row">
                            <div class="col mb-3 phone-autocomplete-container">
                                <label for="phone" class="form-label required-field">شماره تماس</label>
                                <input type="tel" class="form-control" id="phone" name="phone" required placeholder="09123456789" data-form-type="invoice" autocomplete="new-password" autocorrect="off" autocapitalize="off" spellcheck="false">
                                <div class="phone-suggestions" id="invoice-phone-suggestions"></div>
                            </div>
                            <div class="col mb-3">
                                <label for="name" class="form-label required-field">نام و نام خانوادگی</label>
                                <input type="text" class="form-control" id="name" name="name" required>
                            </div>
                            <div class="col mb-3">
                                <label for="national_id" class="form-label">کد ملی</label>
                                <input type="text" class="form-control" id="national_id" name="national_id" maxlength="10">
                            </div>
                            <div class="col mb-3">
                                <label for="birth_date" class="form-label">تاریخ تولد</label>
                                <input type="text" class="form-control warranty-date-input" id="birth_date" name="birth_date" placeholder="مثال: 05031382">
                            </div>
                            <div class="col mb-3">
                                <label for="purchase_date" class="form-label required-field">تاریخ خرید</label>
                                <input type="text" class="form-control" id="purchase_date" name="purchase_date" required readonly>
                            </div>
                            <div class="col mb-3">
                                <label for="car_type" class="form-label">نوع ماشین</label>
                                <input type="text" class="form-control" id="car_type" name="car_type" placeholder="مثال: پراید، پژو 206، سمند">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label for="address" class="form-label">آدرس</label>
                                <textarea class="form-control" id="address" name="address" rows="2"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- ۲. اطلاعات معرف -->
                    <div class="form-section">
                        <h5><i class="fa-solid fa-handshake me-2"></i>۲. اطلاعات معرف</h5>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="referrer_search" class="form-label">جستجوی معرف</label>
                                <div class="position-relative">
                                    <input type="text" class="form-control" id="referrer_search" placeholder="شماره تماس یا نام معرف را تایپ کنید">
                                    <div id="referrer_suggestions" class="suggestions-dropdown" style="display: none;"></div>
                                </div>
                                <button type="button" id="btnQuickAddRef" class="btn btn-sm btn-outline-primary mt-2" onclick="openAddRefModal(document.getElementById('referrer_search').value)">
                                    <i class="fa-solid fa-user-plus"></i> افزودن معرف جدید
                                </button>
                                <input type="hidden" id="referrer_id" name="referrer_id">
                                <input type="hidden" id="referrer_info" name="referrer_info">
                                <div id="selected_referrer" class="mt-2" style="display: none;">
                                    <div class="alert alert-info">
                                        <strong>معرف انتخاب شده:</strong> <span id="referrer_name_display"></span>
                                        <button type="button" class="btn btn-sm btn-outline-danger float-end" onclick="clearReferrer()">حذف</button>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="organization_id" class="form-label">سازمان</label>
                                <select class="form-select" id="organization_id" name="organization_id">
                                    <option value="">انتخاب کنید</option>
                                    <?php foreach ($organizations as $org): ?>
                                        <option value="<?php echo $org['id']; ?>"><?php echo htmlspecialchars($org['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- ۳. اطلاعات فاکتور -->
                    <div class="form-section">
                        <h5><i class="fa-solid fa-file-invoice-dollar me-2"></i>۳. اطلاعات فاکتور</h5>
                    </div>

                    <!-- ۴. محصولات / باطری‌ها -->
                    <div class="form-section">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <h5 class="mb-0"><i class="fa-solid fa-battery-half me-2"></i>۴. محصولات / باطری‌ها</h5>
                        </div>
                        <div id="product-items-container"></div>
                        <div class="text-center mt-3">
                            <button type="button" class="btn btn-outline-primary btn-sm" id="add-product-row">
                                <i class="fa-solid fa-plus"></i> افزودن محصول
                            </button>
                        </div>
                        <p class="text-muted small mb-0 mt-2">برای هر باطری، نام، آمپر، قیمت، تعداد، گارانتی (ماه) و شماره سریال را ثبت کنید. مبلغ کل به صورت خودکار از مجموع این اقلام محاسبه می‌شود.</p>
                    </div>

                    <!-- ۵. باطری‌های فرسوده -->
                    <div class="form-section">
                        <div class="d-flex flex-wrap gap-3 align-items-end justify-content-between mb-3">
                            <h5 class="mb-0"><i class="fa-solid fa-recycle me-2"></i>۵. باطری‌های فرسوده</h5>
                        </div>
                        <div id="used-battery-container" class="d-flex flex-column gap-3"></div>
                        <div class="text-center mt-3">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="add-used-battery-row">
                                <i class="fa-solid fa-plus"></i> افزودن باطری فرسوده
                            </button>
                        </div>
                        <p class="text-muted small mb-0 mt-2">آمپر و قیمت کل (ریال) را به صورت دستی وارد کنید. قیمت کل از مبلغ کل خرید کسر می‌شود.</p>
                    </div>

                    <!-- ۶. اطلاعات پرداخت -->
                    <div class="form-section">
                        <h5><i class="fa-solid fa-credit-card me-2"></i>۶. اطلاعات پرداخت</h5>
                        
                        <!-- مبلغ کل و تخفیف -->
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="total_amount" class="form-label required-field">مبلغ کل پس از کسر فرسوده (ریال)</label>
                                <input type="text" class="form-control price-format" id="total_amount" name="total_amount" required readonly>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="discount_amount" class="form-label">تخفیف (ریال)</label>
                                <input type="text" class="form-control price-format" id="discount_amount" name="discount_amount" oninput="formatNumberInput(this)">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="discount_percent" class="form-label">تخفیف درصد (%)</label>
                                <input type="number" step="0.01" min="0" max="100" class="form-control" id="discount_percent" name="discount_percent">
                            </div>
                        </div>
                        
                        <!-- محاسبه مبلغ نهایی -->
                        <div class="payment-summary">
                            <div class="row mb-2">
                                <div class="col-md-4">
                                    <strong>جمع محصولات: <span id="items_total_summary">0</span> ریال</strong>
                                </div>
                                <div class="col-md-4">
                                    <strong>ارزش باطری فرسوده: <span id="used_total_summary">0</span> ریال</strong>
                                </div>
                                <div class="col-md-4">
                                    <strong>پس از کسر فرسوده: <span id="net_total_summary">0</span> ریال</strong>
                                </div>
                            </div>
                            <div class="row mb-2" id="settlement-summary-row" style="display: none;">
                                <div class="col-md-12">
                                    <strong>تسویه بدهی/بستانکاری: <span id="settlement_adjustment_summary">0</span> ریال</strong>
                                    <span id="settlement_adjustment_reason" class="text-muted ms-2"></span>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-3">
                                    <strong>مبلغ نهایی: <span id="final_amount">0</span> ریال</strong>
                                </div>
                                <div class="col-md-3">
                                    <strong>مجموع پرداختی: <span id="total_paid">0</span> ریال</strong>
                                </div>
                                <div class="col-md-3">
                                    <strong>مانده: <span id="remaining">0</span> ریال</strong>
                                </div>
                                <div class="col-md-3">
                                    <strong>وضعیت مالی: <span id="customer-financial-status-in-summary">-</span></strong>
                                </div>
                            </div>
                            <div class="row mt-3" id="settlement-row" style="display: none;">
                                <div class="col-md-12 text-center">
                                    <button type="button" class="btn btn-primary btn-sm" id="settlement-btn-in-summary" onclick="settleFinancialStatus()">
                                        <i class="fa-solid fa-check"></i> تسویه
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- روش‌های پرداخت -->
                        <div class="payment-methods">
                            <h6 class="mb-4 text-center">
                                <i class="fa-solid fa-credit-card me-2"></i>
                                روش‌های پرداخت
                            </h6>
                            
                            <div class="row">
                                <!-- نقدی -->
                                <div class="col-md-6 col-lg-3 mb-3">
                                    <button type="button" class="btn btn-outline-success w-100 payment-method-btn" onclick="togglePaymentMethod('cash')">
                                        <div class="payment-icon">
                                            <i class="fa-solid fa-money-bill-wave"></i>
                                        </div>
                                        <div class="payment-label">نقدی</div>
                                    </button>
                                </div>

                                <!-- کارتخوان -->
                                <div class="col-md-6 col-lg-3 mb-3">
                                    <button type="button" class="btn btn-outline-primary w-100 payment-method-btn" onclick="togglePaymentMethod('card')">
                                        <div class="payment-icon">
                                            <i class="fa-solid fa-credit-card"></i>
                                        </div>
                                        <div class="payment-label">کارتخوان</div>
                                    </button>
                                </div>

                                <!-- چک -->
                                <div class="col-md-6 col-lg-3 mb-3">
                                    <button type="button" class="btn btn-outline-warning w-100 payment-method-btn" onclick="togglePaymentMethod('check')">
                                        <div class="payment-icon">
                                            <i class="fa-solid fa-money-check"></i>
                                        </div>
                                        <div class="payment-label">چک</div>
                                    </button>
                                </div>

                                <!-- اعتبار -->
                                <div class="col-md-6 col-lg-3 mb-3">
                                    <button type="button" class="btn btn-outline-secondary w-100 payment-method-btn" onclick="togglePaymentMethod('credit')">
                                        <div class="payment-icon">
                                            <i class="fa-solid fa-clock"></i>
                                        </div>
                                        <div class="payment-label">اعتبار</div>
                                    </button>
                                </div>
                            </div>

                            <!-- جزئیات پرداخت‌ها -->
                            <div id="payment-details-container" class="mt-4" style="display: none;">
                                <!-- نقدی -->
                                <div id="cash-payment" class="payment-details" style="display: none;">
                                    <h6 class="mb-3"><i class="fa-solid fa-money-bill-wave me-2"></i>پرداخت نقدی</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <label for="payment_cash" class="form-label">مبلغ نقدی (ریال)</label>
                                            <input type="text" class="form-control price-format" id="payment_cash" name="payment_cash" placeholder="0" oninput="formatNumberInput(this)">
                                        </div>
                                    </div>
                                </div>

                                <!-- کارتخوان -->
                                <div id="card-payment" class="payment-details" style="display: none;">
                                    <h6 class="mb-3"><i class="fa-solid fa-credit-card me-2"></i>پرداخت کارتی</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <label for="payment_card" class="form-label">مبلغ کارتی (ریال)</label>
                                            <input type="text" class="form-control price-format" id="payment_card" name="payment_card" placeholder="0" oninput="formatNumberInput(this)">
                                        </div>
                                    </div>
                                </div>

                                <!-- چک -->
                                <div id="check-payment" class="payment-details" style="display: none;">
                                    <h6 class="mb-3"><i class="fa-solid fa-money-check me-2"></i>پرداخت چکی</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <label for="payment_check" class="form-label">مجموع چک‌ها (ریال)</label>
                                            <input type="text" class="form-control" id="payment_check" name="payment_check" readonly>
                                        </div>
                                    </div>
                                    
                                    <!-- دکمه افزودن چک -->
                                    <div class="text-center mt-3">
                                        <button type="button" class="btn btn-info" onclick="addCheck()">
                                            <i class="fa-solid fa-plus me-1"></i>افزودن چک
                                        </button>
                                    </div>
                                    
                                    <!-- لیست چک‌ها -->
                                    <div id="checks-list" class="mt-3">
                                        <!-- چک‌ها اینجا اضافه می‌شوند -->
                                    </div>
                                </div>

                                <!-- اعتبار -->
                                <div id="credit-payment" class="payment-details" style="display: none;">
                                    <h6 class="mb-3"><i class="fa-solid fa-clock me-2"></i>پرداخت اعتباری</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <label for="credit_due_date" class="form-label">تاریخ سررسید اعتبار</label>
                                            <input type="text" class="form-control warranty-date-input" id="credit_due_date" name="credit_due_date">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="credit_notes" class="form-label">یادداشت اعتبار</label>
                                            <input type="text" class="form-control" id="credit_notes" name="credit_notes">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ۶. یادداشت کلی فاکتور -->
                    <div class="form-section">
                        <h5><i class="fa-solid fa-sticky-note me-2"></i>۶. یادداشت کلی فاکتور</h5>
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label for="notes" class="form-label">یادداشت‌ها</label>
                                <textarea class="form-control" id="notes" name="notes" rows="3"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- دکمه‌های عملیات -->
                    <div class="form-section text-center">
                        <button type="submit" class="btn btn-success btn-lg me-3">
                            <i class="fa-solid fa-save me-2"></i>ثبت فاکتور
                        </button>
                        <button type="button" class="btn btn-secondary btn-lg" onclick="window.location.href='dashboard.php'">
                            <i class="fa-solid fa-arrow-right me-2"></i>بازگشت
                        </button>
                    </div>
                </form>
            </main>
        </div>
    </div>

    <!-- Refined Quick Add Referrer Modal -->
    <div id="addRefModal" class="ref-modal" style="display:none;">
        <div class="ref-modal-content">
            <div class="ref-modal-header">
                <h3>افزودن معرف جدید</h3>
                <button class="close-btn" onclick="closeAddRefModal()">×</button>
            </div>
            <div class="ref-modal-body">
                <label for="newRefName">نام معرف</label>
                <input id="newRefName" type="text" class="form-input" placeholder="مانند: رضا احمدی">
                <label for="newRefPhone">شماره تماس</label>
                <input id="newRefPhone" type="text" class="form-input" placeholder="09xxxxxxxxx">
                <label for="newRefCode">کد معرف (اختیاری)</label>
                <input id="newRefCode" type="text" class="form-input" placeholder="کد معرف اختصاصی">
                <small style="color: #999; font-size: 12px; margin-top: 5px; display: block;">اگر خالی بگذارید، شماره تماس استفاده می‌شود</small>
            </div>
            <div class="ref-modal-footer">
                <button class="btn-save" onclick="submitNewRef()">ذخیره معرف</button>
                <button class="btn-cancel" onclick="closeAddRefModal()">انصراف</button>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script type="text/javascript" src="https://cdn.jsdelivr.net/npm/toastify-js"></script>
    
    <script>
        // اضافه کردن سیستم autofill برای شماره تلفن
        class PhoneSearch {
            constructor(input, suggestionsContainer, form) {
                this.input = input;
                this.suggestionsContainer = suggestionsContainer;
                this.form = form;
                this.debounceTimer = null;
                this.init();
            }

            init() {
                if (!this.input) {
                    console.error('Input element is null!');
                    return;
                }
                
                // غیرفعال کردن autocomplete
                this.input.setAttribute('autocomplete', 'new-password');
                this.input.setAttribute('autocorrect', 'off');
                this.input.setAttribute('autocapitalize', 'off');
                this.input.setAttribute('spellcheck', 'false');
                
                this.input.addEventListener('input', (e) => {
                    this.handleInput(e.target.value);
                });

                this.input.addEventListener('blur', () => {
                    // تاخیر برای اجازه کلیک روی پیشنهادات
                    setTimeout(() => {
                        this.hideSuggestions();
                    }, 200);
                });

                this.input.addEventListener('focus', () => {
                    if (this.input.value.length >= 3) {
                        this.handleInput(this.input.value);
                    }
                });

                // جلوگیری از رفتارهای ناخواسته؛ Tab باید به فیلد بعدی برود (اجازه می‌دهیم)
                // Enter را معادل Tab می‌کنیم تا به فیلد بعدی برود
                this.input.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        focusNextField(this.input, this.form);
                    }
                });
            }

            handleInput(value) {
                clearTimeout(this.debounceTimer);
                
                if (value.length < 3) {
                    this.hideSuggestions();
                    return;
                }

                this.debounceTimer = setTimeout(() => {
                    this.search(value);
                }, 300);
            }

            async search(phone) {
                try {
                    const response = await fetch(`ajax/search_customers.php?phone=${encodeURIComponent(phone)}`);
                    const data = await response.json();

                    if (data.success && data.customers.length > 0) {
                        this.showSuggestions(data.customers);
                    } else {
                        this.hideSuggestions();
                    }
                } catch (error) {
                    console.error('خطا در جستجوی مشتری:', error);
                    this.hideSuggestions();
                }
            }

            showSuggestions(customers) {
                let html = '';
                customers.forEach(customer => {
                    html += `
                        <div class="phone-suggestion-item" data-customer='${JSON.stringify(customer)}'>
                            <div class="customer-name">${customer.name}</div>
                            <div class="customer-details">
                                <small class="text-muted">${customer.phone}</small>
                            </div>
                        </div>
                    `;
                });
                this.suggestionsContainer.innerHTML = html;
                this.suggestionsContainer.classList.add('show');

                // اضافه کردن event listener برای کلیک روی پیشنهادات
                this.suggestionsContainer.querySelectorAll('.phone-suggestion-item').forEach(item => {
                    item.addEventListener('click', (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        const customer = JSON.parse(item.dataset.customer);
                        this.selectCustomer(customer);
                    });
                });
            }

            hideSuggestions() {
                this.suggestionsContainer.classList.remove('show');
            }

            selectCustomer(customer) {
                // پر کردن فیلدهای فرم
                this.form.querySelector('[name="name"]').value = customer.name || '';
                this.form.querySelector('[name="phone"]').value = customer.phone || '';
                this.form.querySelector('[name="national_id"]').value = customer.national_id || '';
                this.form.querySelector('[name="birth_date"]').value = customer.birth_date ? this.formatDate(customer.birth_date) : '';
                this.form.querySelector('[name="address"]').value = customer.address || '';
                
                // تاریخ خرید را پر نکن - کاربر باید خودش وارد کند
                // if (customer.purchase_date) {
                //     this.form.querySelector('[name="purchase_date"]').value = this.formatDate(customer.purchase_date);
                // }
                this.hideSuggestions();
                this.showCustomerInfo(customer);
            }
            
            showCustomerInfo(customer) {
                // استفاده از مجموع کل بدهی/بستانکاری محاسبه شده در سرور
                const debtStatus = parseFloat(customer.total_debt ?? customer.remaining ?? 0) || 0;
                
                // ایجاد پیام اطلاعاتی کامل
                let infoMessage = `اطلاعات مشتری "${customer.name}" بارگذاری شد:\n`;
                infoMessage += `📞 شماره تماس: ${customer.phone}\n`;
                
                if (customer.national_id) {
                    infoMessage += `🆔 کد ملی: ${customer.national_id}\n`;
                }
                
                if (customer.purchase_date) {
                    infoMessage += `📅 تاریخ خرید: ${this.formatDate(customer.purchase_date)}\n`;
                }
                
                // نمایش وضعیت بدهی/بستانکار
                if (debtStatus > 0) {
                    infoMessage += `💰 بدهکار: ${new Intl.NumberFormat('fa-IR').format(debtStatus)} ریال`;
                } else if (debtStatus < 0) {
                    infoMessage += `💚 بستانکار: ${new Intl.NumberFormat('fa-IR').format(Math.abs(debtStatus))} ریال`;
                } else {
                    infoMessage += `✅ تسویه شده`;
                }
                
                // نمایش وضعیت مالی در payment-summary
                this.updateFinancialStatusInSummary(debtStatus);

                // نمایش پیام موفقیت با اطلاعات کامل
                Toastify({
                    text: infoMessage,
                    backgroundColor: '#28a745',
                    gravity: 'top',
                    position: 'right',
                    duration: 5000,
                    close: true
                }).showToast();
                
                // نمایش وضعیت مالی و دکمه‌های عملیاتی
                this.showFinancialStatus(customer, debtStatus);
            }
            
            updateFinancialStatusInSummary(debtStatus) {
                const statusElement = document.getElementById('customer-financial-status-in-summary');
                const settlementRow = document.getElementById('settlement-row');
                const settlementBtn = document.getElementById('settlement-btn-in-summary');
                
                if (!statusElement) return;
                
                if (debtStatus > 0) {
                    // بدهکار
                    statusElement.innerHTML = `<span class="text-danger">بدهکار: ${new Intl.NumberFormat('fa-IR').format(debtStatus)} ریال</span>`;
                    if (settlementRow) settlementRow.style.display = 'block';
                    if (settlementBtn) {
                        settlementBtn.innerHTML = '<i class="fa-solid fa-plus"></i> تسویه (اضافه کردن به مبلغ کل)';
                        settlementBtn.className = 'btn btn-danger btn-sm';
                    }
                } else if (debtStatus < 0) {
                    // بستانکار
                    const creditorAmount = Math.abs(debtStatus);
                    statusElement.innerHTML = `<span class="text-success">بستانکار: ${new Intl.NumberFormat('fa-IR').format(creditorAmount)} ریال</span>`;
                    if (settlementRow) settlementRow.style.display = 'block';
                    if (settlementBtn) {
                        settlementBtn.innerHTML = '<i class="fa-solid fa-minus"></i> تسویه (کم کردن از مبلغ کل)';
                        settlementBtn.className = 'btn btn-success btn-sm';
                    }
                } else {
                    // تسویه شده
                    statusElement.innerHTML = `<span class="text-muted">تسویه شده</span>`;
                    if (settlementRow) settlementRow.style.display = 'none';
                }
            }
            
            showFinancialStatus(customer, debtStatus) {
                // حذف وضعیت قبلی اگر وجود دارد
                const existingStatus = document.getElementById('customer-financial-status');
                if (existingStatus) {
                    existingStatus.remove();
                }
                
                // ذخیره وضعیت بدهی برای استفاده در تابع تسویه
            resetSettlementAdjustment();
                window.invoice_debt_status = debtStatus;
                
                // حالا وضعیت مالی فقط در payment-summary نمایش داده می‌شود
                // و دکمه تسویه هم در payment-summary قرار دارد
            }

            formatDate(dateStr) {
                if (!dateStr) return '';
                
                // اگر تاریخ قبلاً شمسی است، همان را برگردان
                if (dateStr.includes('/')) {
                    return dateStr;
                }
                
                // اگر تاریخ به فرمت YYYY-MM-DD است و سال آن بین 1300 تا 1500 است، احتمالاً شمسی است
                if (dateStr.includes('-')) {
                    const parts = dateStr.split('-');
                    if (parts.length === 3) {
                        const year = parseInt(parts[0]);
                        if (year >= 1300 && year <= 1500) {
                            // تاریخ شمسی است، آن را به فرمت YYYY/MM/DD تبدیل کن
                            return `${parts[0]}/${parts[1]}/${parts[2]}`;
                        }
                    }
                }
                
                // تبدیل تاریخ میلادی به شمسی
                if (dateStr.includes('-')) {
                    const date = new Date(dateStr);
                    if (isNaN(date.getTime())) {
                        return dateStr; // اگر تاریخ معتبر نیست، همان را برگردان
                    }
                    
                    const jalaliDate = new Intl.DateTimeFormat('fa-IR', {
                        year: 'numeric',
                        month: '2-digit',
                        day: '2-digit'
                    }).format(date);
                    return jalaliDate.replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d));
                }
                
                return dateStr;
            }
        }

        // تابع اعتبارسنجی کد ملی
        function validateNationalId(input) {
            const value = input.value.trim();
            const feedback = input.parentNode.querySelector('.national-id-feedback') || createFeedbackElement(input);
            
            if (value === '') {
                // اگر خالی است، پیام را پاک کن
                feedback.style.display = 'none';
                input.classList.remove('is-invalid', 'is-valid');
                return true;
            }
            
            if (value.length !== 10) {
                feedback.textContent = 'کد ملی باید دقیقاً 10 رقم باشد';
                feedback.className = 'national-id-feedback invalid-feedback';
                feedback.style.display = 'block';
                input.classList.add('is-invalid');
                input.classList.remove('is-valid');
                return false;
            }
            
            if (!/^[0-9]{10}$/.test(value)) {
                feedback.textContent = 'کد ملی باید فقط شامل اعداد باشد';
                feedback.className = 'national-id-feedback invalid-feedback';
                feedback.style.display = 'block';
                input.classList.add('is-invalid');
                input.classList.remove('is-valid');
                return false;
            }
            
            // اگر همه چیز درست است
            feedback.textContent = 'کد ملی معتبر است';
            feedback.className = 'national-id-feedback valid-feedback';
            feedback.style.display = 'block';
            input.classList.add('is-valid');
            input.classList.remove('is-invalid');
            return true;
        }
        
        // ایجاد عنصر بازخورد
        function createFeedbackElement(input) {
            const feedback = document.createElement('div');
            feedback.className = 'national-id-feedback';
            feedback.style.display = 'none';
            input.parentNode.appendChild(feedback);
            return feedback;
        }

        // اولیه‌سازی سیستم autofill
        document.addEventListener('DOMContentLoaded', function() {
            const phoneInput = document.querySelector('input[name="phone"][data-form-type]');
            const suggestionsContainer = document.querySelector('#invoice-phone-suggestions');
            const form = document.querySelector('#invoice-customer-form');
            
            if (phoneInput && suggestionsContainer && form) {
                phoneInput.phoneSearch = new PhoneSearch(phoneInput, suggestionsContainer, form);
                // Tab به صورت پیش‌فرض کار می‌کند؛ Enter را به فیلد بعدی می‌بریم
                phoneInput.addEventListener('keydown', function(e){
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        focusNextField(phoneInput, form);
                    }
                });
            }
            
            // اعتبارسنجی کد ملی
            const nationalIdInput = document.getElementById('national_id');
            if (nationalIdInput) {
                nationalIdInput.addEventListener('input', function() {
                    // فقط اعداد را قبول کن
                    this.value = this.value.replace(/[^0-9]/g, '');
                    
                    // محدود کردن به 10 رقم
                    if (this.value.length > 10) {
                        this.value = this.value.substring(0, 10);
                    }
                    
                    // اعتبارسنجی و نمایش پیام
                    validateNationalId(this);
                });
                
                nationalIdInput.addEventListener('blur', function() {
                    validateNationalId(this);
                });
            }
            
            // فرمت کردن اعداد با کاما - کد بهبود یافته
            setTimeout(() => {
                const priceInputs = document.querySelectorAll('.price-format, .check-amount');
                if (priceInputs.length > 0) {
                    priceInputs.forEach(input => {
                        input.addEventListener('input', function() {
                            formatNumberInput(this);
                        });
                        
                        // اعمال فرمت هنگام paste
                        input.addEventListener('paste', function() {
                            setTimeout(() => {
                                formatNumberInput(this);
                            }, 10);
                        });
                    });
                }
            }, 100);
        });

        // Simple number formatting function - just add commas every 3 digits
        function formatNumberInput(input) {
            let value = cleanNumericString(input.value);
            
            if (value) {
                let formattedValue = value.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                input.value = formattedValue;
            } else {
                input.value = '';
            }
            
            // Run calculations
            if (typeof calculatePayments === 'function') {
                calculatePayments();
            }
            if (typeof calculateCheckTotal === 'function') {
                calculateCheckTotal();
            }
        }

        function focusNextField(currentEl, formEl){
            if (!formEl) formEl = currentEl.closest('form');
            if (!formEl) return;
            const selectors = 'input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled])';
            const fields = Array.from(formEl.querySelectorAll(selectors));
            const idx = fields.indexOf(currentEl);
            if (idx > -1 && idx + 1 < fields.length) {
                fields[idx + 1].focus();
            }
        }

        // تابع تسویه وضعیت مالی مشتری
        function settleFinancialStatus() {
            const debtStatus = window.invoice_debt_status;
            if (debtStatus === undefined || debtStatus === 0) {
                alert('وضعیت مالی مشتری تسویه شده است');
                return;
            }

            const adjustmentValue = Math.abs(debtStatus);
            settlementAdjustment = debtStatus > 0 ? adjustmentValue : -adjustmentValue;
            settlementAdjustmentReason = debtStatus > 0 ? 'افزوده شده بابت بدهی قبلی' : 'کسر شده بابت بستانکاری';
            if (settlementAdjustmentField) {
                settlementAdjustmentField.value = settlementAdjustment;
            }
            updateSettlementSummaryDisplay();
            recalculateInvoiceTotals();
            
            Toastify({
                text: debtStatus > 0
                    ? `مبلغ ${new Intl.NumberFormat('fa-IR').format(adjustmentValue)} ریال بابت بدهی قبلی به فاکتور اضافه شد`
                    : `مبلغ ${new Intl.NumberFormat('fa-IR').format(adjustmentValue)} ریال بابت بستانکاری از فاکتور کسر شد`,
                backgroundColor: debtStatus > 0 ? '#dc3545' : '#28a745',
                gravity: 'top',
                position: 'right',
                duration: 3000,
                close: true
            }).showToast();
            
            // مخفی کردن بخش وضعیت مالی
            const financialStatusDiv = document.getElementById('customer-financial-status');
            if (financialStatusDiv) {
                financialStatusDiv.style.display = 'none';
            }
            
            // صفر کردن وضعیت بدهی
            window.invoice_debt_status = 0;
            let settlementFieldFlag = document.querySelector('input[name="financial_settlement"]');
            if (!settlementFieldFlag) {
                settlementFieldFlag = document.createElement('input');
                settlementFieldFlag.type = 'hidden';
                settlementFieldFlag.name = 'financial_settlement';
                document.getElementById('invoice-customer-form').appendChild(settlementFieldFlag);
            }
            settlementFieldFlag.value = '1';
            
            // به‌روزرسانی وضعیت مالی در payment-summary
            const statusElement = document.getElementById('customer-financial-status-in-summary');
            const settlementRow = document.getElementById('settlement-row');
            if (statusElement) {
                statusElement.innerHTML = '<span class="text-muted">تسویه شده</span>';
            }
            if (settlementRow) {
                settlementRow.style.display = 'none';
            }
        }

        let checkCount = 0;
        let discountAmountInput;
        let discountPercentInput;
        let totalAmountInput;
        let isDiscountSyncing = false;
        
        document.addEventListener('DOMContentLoaded', function() {
            discountAmountInput = document.getElementById('discount_amount');
            discountPercentInput = document.getElementById('discount_percent');
            totalAmountInput = document.getElementById('total_amount');
            
            if (discountPercentInput) {
                discountPercentInput.addEventListener('input', function() {
                    updateDiscountAmountFromPercent();
                });
            }
            
            if (discountAmountInput) {
                discountAmountInput.addEventListener('input', function() {
                    if (!isDiscountSyncing) {
                        updateDiscountPercentValue(false);
                    }
                });
            }
            
            if (totalAmountInput) {
                totalAmountInput.addEventListener('input', function() {
                    if (discountPercentInput && discountPercentInput.value) {
                        updateDiscountAmountFromPercent(false);
                    } else {
                        updateDiscountPercentValue(false);
                    }
                });
            }
            
            if (discountAmountInput && discountAmountInput.value) {
                updateDiscountPercentValue(false);
            }
        });
        
        function updateDiscountAmountFromPercent(triggerCalc = true) {
            if (!discountPercentInput || !discountAmountInput) return;
            let percent = parseFloat((discountPercentInput.value || '').replace(',', '.')) || 0;
            if (percent < 0) percent = 0;
            if (percent > 100) percent = 100;
            const total = parseNumericValue(totalAmountInput ? totalAmountInput.value : '');
            const amount = Math.round(total * (percent / 100));
            isDiscountSyncing = true;
            discountAmountInput.value = amount ? amount.toLocaleString('en-US') : '';
            isDiscountSyncing = false;
            recalculateInvoiceTotals();
        }
        
        function updateDiscountPercentValue(triggerCalc = true) {
            if (!discountPercentInput || !discountAmountInput) return;
            if (isDiscountSyncing) return;
            const total = parseNumericValue(totalAmountInput ? totalAmountInput.value : '');
            const amount = parseNumericValue(discountAmountInput.value);
            const percent = total > 0 ? (amount / total) * 100 : 0;
            discountPercentInput.value = percent ? percent.toFixed(2) : '';
            if (triggerCalc) {
                calculatePayments();
            }
        }

        // تنظیم تاریخ امروز
        document.addEventListener('DOMContentLoaded', function() {
            const purchaseDateField = document.getElementById('purchase_date');
            if (purchaseDateField) {
                purchaseDateField.value = getTodayJalali();
            }
        });
        
        function getTodayJalali() {
            const today = new Date();
            const gregorianYear = today.getFullYear();
            const gregorianMonth = today.getMonth() + 1;
            const gregorianDay = today.getDate();
            
            // تبدیل میلادی به شمسی
            const jalali = gregorianToJalali(gregorianYear, gregorianMonth, gregorianDay);
            
            return `${jalali.jy}/${String(jalali.jm).padStart(2, '0')}/${String(jalali.jd).padStart(2, '0')}`;
        }
        
        // تابع تبدیل میلادی به شمسی
        function gregorianToJalali(gy, gm, gd) {
            const g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
            let jy = gy <= 1600 ? 0 : 979;
            gy -= gy <= 1600 ? 621 : 1600;
            const gy2 = (gm > 2) ? (gy + 1) : gy;
            let days = (365 * gy) + (parseInt((gy2 + 3) / 4)) - (parseInt((gy2 + 99) / 100)) + (parseInt((gy2 + 399) / 400)) - 80 + gd + g_d_m[gm - 1];
            jy += 33 * (parseInt(days / 12053));
            days %= 12053;
            jy += 4 * (parseInt(days / 1461));
            days %= 1461;
            if (days > 365) {
                jy += parseInt((days - 1) / 365);
                days = (days - 1) % 365;
            }
            const jm = (days < 186) ? 1 + parseInt(days / 31) : 7 + parseInt((days - 186) / 30);
            const jd = 1 + ((days < 186) ? (days % 31) : ((days - 186) % 30));
            return { jy: jy, jm: jm, jd: jd };
        }

        // فرمت کردن تاریخ (05031382 -> 1382/03/05)
        function formatJalaliDate(input) {
            input.addEventListener('input', function() {
                let value = this.value.replace(/\D/g, '');
                if (value.length >= 8) {
                    let day = value.substring(0, 2);
                    let month = value.substring(2, 4);
                    let year = value.substring(4, 8);
                    this.value = year + '/' + month + '/' + day;
                } else if (value.length > 0) {
                    // نمایش جزئی در حین تایپ
                    this.value = value;
                } else {
                    this.value = '';
                }
            });
            
            // اضافه کردن event listener برای paste
            input.addEventListener('paste', function(e) {
                setTimeout(() => {
                    let value = this.value.replace(/\D/g, '');
                    if (value.length >= 8) {
                        let day = value.substring(0, 2);
                        let month = value.substring(2, 4);
                        let year = value.substring(4, 8);
                        this.value = year + '/' + month + '/' + day;
                    }
                }, 10);
            });
        }

        // اعمال فرمت تاریخ به تمام فیلدهای تاریخ
        document.querySelectorAll('.warranty-date-input').forEach(formatJalaliDate);

        // جستجوی معرف
        let referrerSearchTimeout;
        document.getElementById('referrer_search').addEventListener('input', function() {
            const query = this.value.trim();
            if (query.length < 2) {
                document.getElementById('referrer_suggestions').style.display = 'none';
                return;
            }

            clearTimeout(referrerSearchTimeout);
            referrerSearchTimeout = setTimeout(() => {
                searchReferrers(query);
            }, 300);
        });

        function searchReferrers(query) {
            fetch(`ajax/search_referrers_simple.php?q=${encodeURIComponent(query)}`)
                .then(response => response.json())
                .then(data => {
                    const suggestions = document.getElementById('referrer_suggestions');
                    suggestions.innerHTML = '';
                    
                    if (data.success && data.referrers.length > 0) {
                        data.referrers.forEach(referrer => {
                            const item = document.createElement('div');
                            item.className = 'suggestion-item ref-item';
                            item.innerHTML = `
                                <span class="ref-name">${referrer.name}</span> -
                                <span class="ref-phone">${referrer.phone}</span> |
                                <span class="ref-manager">مدیر: ${referrer.manager_name}</span>
                            `;
                            item.onclick = () => selectReferrer(referrer);
                            suggestions.appendChild(item);
                        });
                        suggestions.style.display = 'block';
                    } else {
                        // نمایش پیام "نتیجه‌ای یافت نشد"
                        const noResult = document.createElement('div');
                        noResult.className = 'suggestion-item text-muted text-center';
                        noResult.innerHTML = '<i class="fa-solid fa-search"></i> نتیجه‌ای یافت نشد';
                        suggestions.appendChild(noResult);
                        suggestions.style.display = 'block';
                    }
                })
                .catch(error => {
                    console.error('Error searching referrers:', error);
                    const suggestions = document.getElementById('referrer_suggestions');
                    suggestions.innerHTML = '<div class="suggestion-item text-danger text-center"><i class="fa-solid fa-exclamation-triangle"></i> خطا در جستجو</div>';
                    suggestions.style.display = 'block';
                });
        }

        function selectReferrer(referrer) {
            document.getElementById('referrer_id').value = referrer.id;
            document.getElementById('referrer_info').value = referrer.name;
            document.getElementById('referrer_name_display').textContent = referrer.name + ' - ' + referrer.phone;
            document.getElementById('selected_referrer').style.display = 'block';
            document.getElementById('referrer_search').value = '';
            document.getElementById('referrer_suggestions').style.display = 'none';
        }

        function clearReferrer() {
            document.getElementById('referrer_id').value = '';
            document.getElementById('referrer_info').value = '';
            document.getElementById('selected_referrer').style.display = 'none';
        }

        // مخفی کردن پیشنهادات هنگام کلیک خارج از آن
        document.addEventListener('click', function(e) {
            if (!e.target.closest('#referrer_search') && !e.target.closest('#referrer_suggestions')) {
                document.getElementById('referrer_suggestions').style.display = 'none';
            }
        });

        // Quick Add Referrer Handlers (Refined)
        function openAddRefModal(term=''){
            const modal = document.getElementById('addRefModal');
            const nameInput = document.getElementById('newRefName');
            modal.style.display = 'flex';
            if (term && nameInput) nameInput.value = term;
        }
        function closeAddRefModal(){
            document.getElementById('addRefModal').style.display = 'none';
        }
        // فلگ برای جلوگیری از ارسال مجدد
        let isSubmitting = false;
        
        function submitNewRef(){
            // جلوگیری از ارسال مجدد
            if (isSubmitting) {
                return;
            }
            
            const name = document.getElementById('newRefName').value.trim();
            const phone = document.getElementById('newRefPhone').value.trim();
            const referralCode = document.getElementById('newRefCode').value.trim();
            
            if(!name || !phone){ alert('نام و شماره الزامی است'); return; }
            
            // غیرفعال کردن دکمه
            isSubmitting = true;
            const saveBtn = document.querySelector('.btn-save');
            const originalText = saveBtn.innerHTML;
            saveBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> در حال ثبت...';
            saveBtn.disabled = true;
            
            const body = new URLSearchParams();
            body.append('name', name);
            body.append('phone', phone);
            body.append('referral_code', referralCode);
            
            fetch('ajax/add_referrer_public.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body })
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'success'){
                        closeAddRefModal();
                        selectReferrer({ id: data.id, name, phone });
                        // پاک کردن فیلدهای فرم
                        document.getElementById('newRefName').value = '';
                        document.getElementById('newRefPhone').value = '';
                        document.getElementById('newRefCode').value = '';
                    } else if (data.msg === 'code_exists'){
                        alert('این کد معرف قبلاً استفاده شده است. لطفاً کد دیگری انتخاب کنید.');
                    } else if (data.msg === 'duplicate'){
                        alert('این شماره قبلاً به عنوان معرف ثبت شده است');
                    } else if (data.msg === 'manager_phone'){
                        alert('این شماره تلفن متعلق به یک منیجر است و نمی‌تواند به عنوان معرف ثبت شود.');
                    } else {
                        alert('خطا در ثبت معرف');
                    }
                })
                .catch(() => alert('خطا در ارتباط با سرور'))
                .finally(() => {
                    // فعال کردن مجدد دکمه
                    isSubmitting = false;
                    saveBtn.innerHTML = originalText;
                    saveBtn.disabled = false;
                });
        }

        // Handle فرم submit
        document.getElementById('invoice-customer-form').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);
            
            // نمایش loading
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> در حال ثبت...';
            submitBtn.disabled = true;
            
            fetch('ajax/save_invoice_new.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('فاکتور با موفقیت ثبت شد! شماره فاکتور: ' + data.invoice_number);
                    this.reset();
                    // بازگشت به داشبورد
                    window.location.href = 'dashboard.php';
                } else {
                    alert('خطا در ثبت فاکتور: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('خطا در ارتباط با سرور');
            })
            .finally(() => {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            });
        });

        let productIndex = 0;
        let usedBatteryIndex = 0;
        let currentInvoiceTotals = {
            itemsTotal: 0,
            usedTotal: 0,
            netTotal: 0,
            discountAmount: 0,
            settlementAdjustment: 0,
            finalAmount: 0
        };
        let settlementAdjustment = 0;
        let settlementAdjustmentReason = '';
        const settlementAdjustmentField = document.getElementById('settlement_adjustment');

        const digitMap = {
            '۰': '0', '۱': '1', '۲': '2', '۳': '3', '۴': '4',
            '۵': '5', '۶': '6', '۷': '7', '۸': '8', '۹': '9',
            '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4',
            '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9'
        };

        function normalizeDigits(value) {
            if (!value) return '';
            return value.toString().replace(/[۰-۹٠-٩]/g, char => digitMap[char] ?? char);
        }

        function cleanNumericString(value) {
            const normalized = normalizeDigits(value);
            return normalized ? normalized.replace(/[^\d]/g, '') : '';
        }

        function parseNumericValue(val) {
            const cleanVal = cleanNumericString(val);
            return cleanVal ? parseInt(cleanVal, 10) : 0;
        }

        function updateSettlementSummaryDisplay() {
            const row = document.getElementById('settlement-summary-row');
            const amountEl = document.getElementById('settlement_adjustment_summary');
            const reasonEl = document.getElementById('settlement_adjustment_reason');
            if (!row || !amountEl || !reasonEl) return;

            if (!settlementAdjustment || settlementAdjustment === 0) {
                row.style.display = 'none';
                amountEl.textContent = '0';
                amountEl.classList.remove('text-danger', 'text-success');
                reasonEl.textContent = '';
                return;
            }

            const formatted = Math.abs(settlementAdjustment).toLocaleString('fa-IR');
            const prefix = settlementAdjustment > 0 ? '+' : '-';
            amountEl.textContent = `${prefix} ${formatted}`;
            amountEl.classList.remove('text-danger', 'text-success');
            amountEl.classList.add(settlementAdjustment > 0 ? 'text-danger' : 'text-success');
            reasonEl.textContent = settlementAdjustmentReason || (settlementAdjustment > 0 ? 'افزوده شده بابت بدهی قبلی' : 'کسر شده بابت بستانکاری');
            row.style.display = 'block';
        }

        function resetSettlementAdjustment() {
            settlementAdjustment = 0;
            settlementAdjustmentReason = '';
            if (settlementAdjustmentField) {
                settlementAdjustmentField.value = '0';
            }
            updateSettlementSummaryDisplay();
        }

        resetSettlementAdjustment();
        window.invoice_debt_status = 0;

        document.addEventListener('DOMContentLoaded', function() {
            const discountInput = document.getElementById('discount_amount');
            if (discountInput) {
                discountInput.addEventListener('input', function() {
                    formatNumberInput(this);
                    recalculateInvoiceTotals();
                });
            }

            const addProductBtn = document.getElementById('add-product-row');
            if (addProductBtn) {
                addProductBtn.addEventListener('click', function() {
                    addProductRow();
                });
            }

            const addUsedBtn = document.getElementById('add-used-battery-row');
            if (addUsedBtn) {
                addUsedBtn.addEventListener('click', function() {
                    addUsedBatteryRow();
                });
            }

            // نرخ فرسوده کلی دیگر استفاده نمی‌شود - هر ردیف نرخ خودش را دارد

            addProductRow();
            recalculateInvoiceTotals();
        });

        function addProductRow(prefill = {}) {
            const container = document.getElementById('product-items-container');
            const index = productIndex++;
            const rowHtml = `
                <div class="product-row card shadow-sm" data-index="${index}">
                    <button type="button" class="btn btn-link text-danger remove-product" onclick="removeProductRow(${index})" title="حذف محصول">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                    <div class="row g-3">
                        <div class="col-lg-3 col-md-4">
                            <label class="form-label required-field">نام محصول</label>
                            <input type="text" class="form-control" name="items[${index}][item_name]" value="${prefill.item_name || ''}" required>
                        </div>
                        <div class="col-lg-2 col-md-4">
                            <label class="form-label">آمپر</label>
                            <input type="text" class="form-control" name="items[${index}][ampere]" value="${prefill.ampere || ''}">
                        </div>
                        <div class="col-lg-2 col-md-4">
                            <label class="form-label required-field">قیمت (ریال)</label>
                            <input type="text" class="form-control price-format item-price" name="items[${index}][price]" value="${prefill.price || ''}" required>
                        </div>
                        <div class="col-lg-1 col-md-3" style="display: none;">
                            <label class="form-label">تعداد</label>
                            <input type="number" min="1" class="form-control item-qty" name="items[${index}][quantity]" value="1">
                        </div>
                        <div class="col-lg-2 col-md-4">
                            <label class="form-label">تاریخ گارانتی</label>
                            <input type="text" class="form-control warranty-date-input" name="items[${index}][warranty_date]" value="${prefill.warranty_date || ''}" placeholder="مثال: 05031382">
                        </div>
                        <div class="col-lg-2 col-md-4">
                            <label class="form-label">شماره سریال</label>
                            <input type="text" class="form-control" name="items[${index}][serial_number]" value="${prefill.serial_number || ''}">
                        </div>
                    </div>
                </div>
            `;
            container.insertAdjacentHTML('beforeend', rowHtml);
            const row = container.querySelector(`.product-row[data-index="${index}"]`);
            if (row) {
                row.querySelectorAll('.price-format').forEach(input => {
                    input.addEventListener('input', function() {
                        formatNumberInput(this);
                        recalculateInvoiceTotals();
                    });
                });
                const qtyInput = row.querySelector('.item-qty');
                if (qtyInput) {
                    qtyInput.addEventListener('input', function() {
                        if (!this.value || parseInt(this.value, 10) < 1) {
                            this.value = 1;
                        }
                        recalculateInvoiceTotals();
                    });
                }
                // اعمال فرمت تاریخ به فیلد گارانتی
                const warrantyInput = row.querySelector('.warranty-date-input');
                if (warrantyInput) {
                    formatJalaliDate(warrantyInput);
                }
            }
            updateProductRemoveButtons();
            recalculateInvoiceTotals();
        }

        function removeProductRow(index) {
            const container = document.getElementById('product-items-container');
            const rows = container.querySelectorAll('.product-row');
            if (rows.length <= 1) {
                alert('حداقل یک محصول باید ثبت شود.');
                return;
            }
            const row = container.querySelector(`.product-row[data-index="${index}"]`);
            if (row) {
                row.remove();
                updateProductRemoveButtons();
                recalculateInvoiceTotals();
            }
        }

        function updateProductRemoveButtons() {
            const container = document.getElementById('product-items-container');
            const rows = container.querySelectorAll('.product-row');
            const hideButtons = rows.length <= 1;
            rows.forEach(row => {
                const btn = row.querySelector('.remove-product');
                if (btn) {
                    btn.style.display = hideButtons ? 'none' : 'inline-flex';
                }
            });
        }

        function addUsedBatteryRow(prefill = {}) {
            const container = document.getElementById('used-battery-container');
            const index = usedBatteryIndex++;
            const priceValue = prefill.price || '';
            const rowHtml = `
                <div class="used-battery-row card shadow-sm" data-index="${index}">
                    <button type="button" class="btn btn-link text-danger remove-used-battery" onclick="removeUsedBatteryRow(${index})" title="حذف">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">آمپر</label>
                            <input type="text" class="form-control used-battery-amp" name="used_batteries[${index}][ampere]" value="${prefill.ampere || ''}" placeholder="مثال: 60">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">قیمت کل (ریال)</label>
                            <input type="text" class="form-control price-format used-battery-price" name="used_batteries[${index}][price]" value="${priceValue}" placeholder="مثال: 900000">
                        </div>
                    </div>
                </div>
            `;
            container.insertAdjacentHTML('beforeend', rowHtml);
            const row = container.querySelector(`.used-battery-row[data-index="${index}"]`);
            if (row) {
                const ampInput = row.querySelector('.used-battery-amp');
                const priceInput = row.querySelector('.used-battery-price');
                
                if (ampInput) {
                    ampInput.addEventListener('input', function() {
                        this.value = cleanNumericString(this.value);
                        recalculateInvoiceTotals();
                    });
                }
                
                if (priceInput) {
                    priceInput.addEventListener('input', function() {
                        formatNumberInput(this);
                        recalculateInvoiceTotals();
                    });
                }
            }
            recalculateInvoiceTotals();
        }

        function removeUsedBatteryRow(index) {
            const row = document.querySelector(`.used-battery-row[data-index="${index}"]`);
            if (row) {
                row.remove();
                recalculateInvoiceTotals();
            }
        }

        // Function removed - price is now manually entered

        function recalculateInvoiceTotals() {
            const totalAmountInput = document.getElementById('total_amount');
            let itemsTotal = 0;
            document.querySelectorAll('#product-items-container .product-row').forEach(row => {
                const priceInput = row.querySelector('.item-price');
                const qtyInput = row.querySelector('.item-qty');
                const price = priceInput ? parseNumericValue(priceInput.value) : 0;
                const qty = qtyInput ? Math.max(1, parseInt(qtyInput.value, 10) || 1) : 1;
                itemsTotal += price * qty;
            });

            let usedTotal = 0;
            document.querySelectorAll('#used-battery-container .used-battery-row').forEach(row => {
                const priceInput = row.querySelector('.used-battery-price');
                const price = priceInput ? parseNumericValue(priceInput.value) : 0;
                usedTotal += price;
            });

            const discountInput = document.getElementById('discount_amount');
            const discountAmount = discountInput ? parseNumericValue(discountInput.value) : 0;

            // Allow negative totals (credit/bostankar scenario)
            const netTotal = itemsTotal - usedTotal;
            const baseFinal = netTotal - discountAmount;
            const adjustedFinal = baseFinal + settlementAdjustment;

            if (totalAmountInput) {
                // Allow negative values to be displayed
                totalAmountInput.value = netTotal !== 0 ? netTotal.toLocaleString('en-US') : '';
            }
            document.getElementById('items_total_summary').textContent = itemsTotal.toLocaleString('fa-IR');
            document.getElementById('used_total_summary').textContent = usedTotal.toLocaleString('fa-IR');
            document.getElementById('net_total_summary').textContent = netTotal.toLocaleString('fa-IR');
            updateSettlementSummaryDisplay();
            document.getElementById('final_amount').textContent = adjustedFinal.toLocaleString('fa-IR');

            currentInvoiceTotals = {
                itemsTotal,
                usedTotal,
                netTotal,
                discountAmount,
                settlementAdjustment,
                finalAmount: adjustedFinal
            };

            calculatePayments();
        }

        // مدیریت روش‌های پرداخت
        function togglePaymentMethod(method) {
            const details = document.getElementById(method + '-payment');
            const container = document.getElementById('payment-details-container');
            const button = event.target.closest('.payment-method-btn');
            
            // مخفی کردن تمام جزئیات
            document.querySelectorAll('.payment-details').forEach(detail => {
                detail.style.display = 'none';
            });
            
            // حذف کلاس active از تمام دکمه‌ها
            document.querySelectorAll('.payment-method-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            if (details.style.display === 'none') {
                details.style.display = 'block';
                container.style.display = 'block';
                button.classList.add('active');
            } else {
                container.style.display = 'none';
            }
        }

        // افزودن چک
        function addCheck() {
            checkCount++;
            const checksList = document.getElementById('checks-list');
            
            const checkHtml = `
                <div class="card mb-3" id="check-${checkCount}">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h6 class="mb-0">چک شماره ${checkCount}</h6>
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeCheck(${checkCount})">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 mb-2">
                                <label class="form-label">مبلغ (ریال)</label>
                                <input type="text" class="form-control check-amount" name="check_${checkCount}_amount" oninput="formatNumberInput(this)">
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="form-label">نام بانک</label>
                                <input type="text" class="form-control" name="check_${checkCount}_bank_name">
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="form-label">کد شعبه</label>
                                <input type="text" class="form-control" name="check_${checkCount}_branch_code">
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="form-label">شماره سریال</label>
                                <input type="text" class="form-control" name="check_${checkCount}_serial_number">
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="form-label">تاریخ دریافت</label>
                                <input type="text" class="form-control warranty-date-input" name="check_${checkCount}_received_date">
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="form-label">تاریخ سررسید</label>
                                <input type="text" class="form-control warranty-date-input" name="check_${checkCount}_due_date">
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="form-label">کد صیادی</label>
                                <input type="text" class="form-control" name="check_${checkCount}_sayadi_id">
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="form-label">شماره حساب</label>
                                <input type="text" class="form-control" name="check_${checkCount}_account_number">
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            checksList.insertAdjacentHTML('beforeend', checkHtml);
            
            // اعمال فرمت تاریخ به فیلدهای جدید
            const newCheck = document.getElementById(`check-${checkCount}`);
            newCheck.querySelectorAll('.warranty-date-input').forEach(formatJalaliDate);
        }

        // حذف چک
        function removeCheck(checkId) {
            const checkElement = document.getElementById(`check-${checkId}`);
            checkElement.remove();
            calculateCheckTotal();
        }

        // محاسبه خودکار مبلغ چک
        function calculateCheckTotal() {
            let total = 0;
            document.querySelectorAll('.check-amount').forEach(input => {
                if (input.value) {
                    total += parseNumericValue(input.value);
                }
            });
            document.getElementById('payment_check').value = total.toLocaleString('fa-IR');
            calculatePayments();
        }

        // محاسبه پرداخت‌ها
        function calculatePayments() {
            const cashPayment = parseNumericValue(document.getElementById('payment_cash').value);
            const cardPayment = parseNumericValue(document.getElementById('payment_card').value);
            const checkPayment = parseNumericValue(document.getElementById('payment_check').value);
            
            const finalAmount = currentInvoiceTotals.finalAmount || 0;
            const totalPaid = cashPayment + cardPayment + checkPayment;
            const remaining = finalAmount - totalPaid;
            
            document.getElementById('final_amount').textContent = finalAmount.toLocaleString('fa-IR');
            document.getElementById('total_paid').textContent = totalPaid.toLocaleString('fa-IR');
            document.getElementById('remaining').textContent = remaining.toLocaleString('fa-IR');
        }

    </script>
            </div>
        </main>
    </div>
</body>
</html>

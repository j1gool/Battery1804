<?php

require_once 'config.php';
require_once 'Manager/includes/sidebar.php';
// require_once 'api.php'; // اتصال به سیستم حسابداری - موقتاً غیرفعال

// این توابع در config.php تعریف شده‌اند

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

// بررسی رول کاربر - منیجرها نباید به این صفحه دسترسی داشته باشند
if (isset($_SESSION['role']) && $_SESSION['role'] === 'manager') {
    redirect('Manager/manager/commission.php');
}

// ادمین‌ها به داشبورد مدیریت هدایت می‌شوند
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    redirect('admin/dashboard.php');
}

// پاک کردن تمام پیام‌های قدیمی
if (isset($_SESSION['validation_errors'])) {
    unset($_SESSION['validation_errors']);
}

// پاک کردن تمام alert ها
$alert = '';
unset($_SESSION['alert']);
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);

// پاک کردن alert ها از GET parameters
if (isset($_GET['alert'])) {
    unset($_GET['alert']);
}
if (isset($_GET['success'])) {
    unset($_GET['success']);
}
if (isset($_GET['error'])) {
    unset($_GET['error']);
}

// بررسی ورود کاربر
if (!isLoggedIn()) {
    header('Location: login.php');
    exit();
}

$db = Database::getInstance();
$alert = '';

// ==================== عملیات CRUD ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['register_referrer'])) {
        if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
            $alert = Utils::createAlert('🔒 خطای امنیتی!', 'danger');
        } else {
            $referrerName = Utils::sanitize(isset($_POST['referrer_name']) ? $_POST['referrer_name'] : '');
            $referrerPhone = Utils::sanitize(isset($_POST['referrer_phone']) ? $_POST['referrer_phone'] : '');
            $referrerNationalId = Utils::sanitize(isset($_POST['referrer_national_id']) ? $_POST['referrer_national_id'] : '');
            
            if (empty($referrerName) || empty($referrerPhone)) {
                $alert = Utils::createAlert('نام و شماره تماس معرف الزامی است.', 'danger');
            } elseif (!Utils::validatePhone($referrerPhone)) {
                $alert = Utils::createAlert('فرمت شماره تماس معتبر نیست.', 'danger');
            } else {
                try {
                    // بررسی اینکه شماره تلفن متعلق به یک منیجر نباشد
                    $db->query("SELECT id, name FROM users WHERE phone = :phone AND role = 'manager'", ['phone' => $referrerPhone]);
                    if ($db->rowCount() > 0) {
                        $manager = $db->getOne();
                        $alert = Utils::createAlert('این شماره تلفن متعلق به یک منیجر است و نمی‌تواند به عنوان معرف ثبت شود.', 'warning');
                    } else {
                        // بررسی تکراری نبودن شماره تلفن
                        $db->query("SELECT COUNT(*) as count FROM referrers WHERE phone = :phone", ['phone' => $referrerPhone]);
                        $result = $db->getOne();
                        
                        if ($result && $result['count'] > 0) {
                            $alert = Utils::createAlert('این شماره تماس قبلاً به عنوان معرف ثبت شده است.', 'warning');
                        } else {
                        // تولید کد معرف (10 رقم اول شماره تلفن)
                        $referralCode = substr($referrerPhone, 0, 10);
                        
                        // ثبت معرف جدید
                        $db->query("
                            INSERT INTO referrers (name, phone, national_id, referral_code) 
                            VALUES (:name, :phone, :national_id, :referral_code)
                        ", [
                            'name' => $referrerName,
                            'phone' => $referrerPhone,
                            'national_id' => !empty($referrerNationalId) ? $referrerNationalId : null,
                            'referral_code' => $referralCode
                        ]);
                        
                        // لاگ کردن ثبت معرف
                        Utils::logSystem("معرف جدید از طریق مودال سریع ثبت شد: {$referrerName} ({$referrerPhone}) - کد معرف: {$referralCode}", 'info', isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null);
                        
                            $alert = Utils::createAlert("معرف {$referrerName} با موفقیت ثبت شد. کد معرف: {$referralCode}", 'success');
                        }
                    }
                } catch (PDOException $e) {
                    Utils::logSystem("Database error on registering referrer: " . $e->getMessage(), 'error');
                    $alert = Utils::createAlert('خطا در ثبت معرف در پایگاه داده.', 'danger');
                }
            }
        }
    } elseif (isset($_POST['delete_customer'])) {
        if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
            $alert = Utils::createAlert('🔒 خطای امنیتی!', 'danger');
        } else {
            $customerId = (int)$_POST['customer_id'];
            if ($customerId > 0) {
                try {
                $db->query("DELETE FROM customers WHERE id = :id", ['id' => $customerId]);
                redirect('dashboard.php');
                } catch (PDOException $e) {
                    Utils::logSystem("Database error on deleting customer: " . $e->getMessage(), 'error', isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null);
                    $alert = Utils::createAlert('خطا در حذف فاکتور. لطفاً دوباره تلاش کنید.', 'danger');
                }
            }
        }
    }

    if (isset($_POST['settle_credit'])) {
        if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
            $alert = Utils::createAlert('🔒 خطای امنیتی!', 'danger');
        } else {
            $customerId = (int)$_POST['customer_id'];
            if ($customerId > 0) {
                try {
            $db->query("UPDATE customers SET payment_credit = 0, credit_notes = CONCAT(IFNULL(credit_notes, ''), '\nتسویه شده در تاریخ: " . JalaliDate::today() . "') WHERE id = :id", ['id' => $customerId]);
            redirect('dashboard.php');
                } catch (PDOException $e) {
                    Utils::logSystem("Database error on settling credit: " . $e->getMessage(), 'error', isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null);
                    $alert = Utils::createAlert('❌ خطا در تسویه حساب. لطفاً دوباره تلاش کنید.', 'danger');
                }
            }
        }
    }
}

// New alert type for API warnings
if (isset($_SESSION['operationAlert'])) {
    $alert .= Utils::createAlert($_SESSION['operationAlert'], 'warning');
    unset($_SESSION['operationAlert']);
}

// واکشی لیست ارگان‌ها
try {
    $db->query("SELECT id, name FROM organizations ORDER BY name ASC");
    $organizations = $db->getAll();
} catch (PDOException $e) {
    $organizations = [];
    $alert .= Utils::createAlert('⚠️ جدول ارگان‌ها یافت نشد.', 'warning');
}

// دریافت آمار کلی
$db->query("SELECT COUNT(*) as total FROM customers");
$result = $db->getOne();
$totalCustomers = ($result && isset($result['total'])) ? $result['total'] : 0;

$db->query("SELECT COUNT(*) as total FROM customers WHERE purchase_date >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)");
$result = $db->getOne();
$newCustomersThisMonth = ($result && isset($result['total'])) ? $result['total'] : 0;

$db->query("SELECT COUNT(*) as total FROM messages WHERE status = 'sent'");
$result = $db->getOne();
$totalMessagesSent = ($result && isset($result['total'])) ? $result['total'] : 0;
try {
    $db->query("SELECT COUNT(*) as count FROM referrers");
    $result = $db->getOne();
    $referrerCount = ($result && isset($result['count'])) ? $result['count'] : 0;
} catch (PDOException $e) {
    $referrerCount = 0;
}

// تولید شماره فاکتور جدید
function generateInvoiceNumber($db)
{
    $db->query("SELECT MAX(CAST(invoice_number AS UNSIGNED)) as last_num FROM customers");
    $result = $db->getOne();
    $lastInvoiceNum = ($result && isset($result['last_num'])) ? $result['last_num'] : 0;
    $nextNum = $lastInvoiceNum + 1;
    // Logic from original user file to format invoice number
    if ($nextNum < 100) {
        return str_pad($nextNum, 2, '0', STR_PAD_LEFT);
    } else {
        return '0' . $nextNum;
    }
}
$newInvoiceNumber = generateInvoiceNumber($db);


function buildCustomerQueryParams($post)
{
    $params = [
        'name' => Utils::sanitize(isset($post['name']) ? $post['name'] : ''),
        'phone' => Utils::sanitize(isset($post['phone']) ? $post['phone'] : ''),
        'nationalId' => Utils::sanitize(isset($post['national_id']) ? $post['national_id'] : null),
        'address' => Utils::sanitize(isset($post['address']) ? $post['address'] : null),
        'organizationId' => (isset($post['organization_id']) && !empty($post['organization_id'])) ? (int)$post['organization_id'] : null,
        'invoiceNumber' => Utils::sanitize(isset($post['invoice_number']) ? $post['invoice_number'] : null),
        'new_battery_ampere' => Utils::sanitize(isset($post['new_battery_ampere']) ? $post['new_battery_ampere'] : ''),
        'new_battery_type' => Utils::sanitize(isset($post['new_battery_type']) ? $post['new_battery_type'] : ''),
        'battery_serial_number' => Utils::sanitize(isset($post['battery_serial_number']) ? $post['battery_serial_number'] : null),
        'used_battery_received' => isset($_POST['used_battery_received']) && $_POST['used_battery_received'] == '1' ? '1' : '0',
        'used_battery_ampere' => (isset($_POST['used_battery_received']) && $_POST['used_battery_received'] == '1') ? Utils::sanitize(isset($post['used_battery_ampere']) ? $post['used_battery_ampere'] : null) : null,
        'used_battery_type' => (isset($_POST['used_battery_received']) && $_POST['used_battery_received'] == '1') ? Utils::sanitize(isset($post['used_battery_type']) ? $post['used_battery_type'] : null) : null,
        'used_battery_desc' => (isset($_POST['used_battery_received']) && $_POST['used_battery_received'] == '1') ? Utils::sanitize(isset($post['used_battery_desc']) ? $post['used_battery_desc'] : null) : null,
        'total_amount' => filter_var(str_replace(',', '', isset($post['total_amount']) ? $post['total_amount'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
        'discount_amount' => filter_var(str_replace(',', '', isset($post['discount_amount']) ? $post['discount_amount'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
        'notes' => Utils::sanitize(isset($post['notes']) ? $post['notes'] : null),
        'referrerId' => !empty($post['referrer_id']) ? (int)$post['referrer_id'] : null,
        'referrerName' => Utils::sanitize(isset($post['referrer_info']) ? $post['referrer_info'] : null),
        'payment_cash' => filter_var(str_replace(',', '', isset($post['payment_cash']) ? $post['payment_cash'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
        'payment_card' => filter_var(str_replace(',', '', isset($post['payment_card']) ? $post['payment_card'] : 0), FILTER_SANITIZE_NUMBER_INT) ?: 0,
        'credit_notes' => Utils::sanitize(isset($post['credit_notes']) ? $post['credit_notes'] : null),
    ];

    $params['birthDate'] = empty($post['birth_date']) ? null : toStandardJalaliFormat(Utils::sanitize($post['birth_date']));
    $params['purchaseDate'] = toStandardJalaliFormat(Utils::sanitize($post['purchase_date']));
    $params['warrantyDate'] = empty($post['warranty_date']) ? null : toStandardJalaliFormat(Utils::sanitize($post['warranty_date']));
    $params['credit_due_date'] = empty($post['credit_due_date']) ? null : toStandardJalaliFormat(Utils::sanitize($post['credit_due_date']));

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

    $final_amount = $params['total_amount'] - $params['discount_amount'];
    $total_paid = $params['payment_cash'] + $params['payment_card'] + $params['payment_check'];
    
    // بررسی استفاده از بستانکار
    $useCreditor = isset($_POST['use_creditor']) && $_POST['use_creditor'] === 'on';
    $creditorAmount = 0;
    
    if ($useCreditor && !empty($params['phone'])) {
        // دریافت مبلغ بستانکار مشتری
        $db = Database::getInstance();
        $db->query("SELECT SUM(creditor_amount) as total_creditor FROM customers WHERE phone = :phone", ['phone' => $params['phone']]);
        $creditorResult = $db->getOne();
        $creditorAmount = (int)($creditorResult['total_creditor'] ?? 0);
        
        if ($creditorAmount > 0) {
            // کم کردن مبلغ بستانکار از مبلغ نهایی
            $final_amount = max(0, $final_amount - $creditorAmount);
        }
    }
    
    $params['payment_credit'] = max(0, $final_amount - $total_paid);

    return $params;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_customer'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('🔒 خطای امنیتی!', 'danger');
    } else {
        $name = Utils::sanitize(isset($_POST['name']) ? $_POST['name'] : '');
        $phone = Utils::sanitize(isset($_POST['phone']) ? $_POST['phone'] : '');
        $nationalId = Utils::sanitize(isset($_POST['national_id']) ? $_POST['national_id'] : '');
        
        // ساخت پارامترها برای validation
        $params = buildCustomerQueryParams($_POST);
        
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
        
        // فعال کردن validation برای فیلدهای باطری نو
        if (empty($params['new_battery_ampere']) || trim($params['new_battery_ampere']) === '') {
            $validationErrors[] = 'آمپر باطری نو الزامی است.';
        }
        
        if (empty($params['new_battery_type']) || trim($params['new_battery_type']) === '') {
            $validationErrors[] = 'نوع باطری نو الزامی است.';
        }
        
        // validation برای باطری فرسوده (همه فیلدها اختیاری هستند)
        // if (isset($_POST['used_battery_received']) && $_POST['used_battery_received'] == '1') {
        //     if (empty($params['used_battery_ampere']) || trim($params['used_battery_ampere']) === '') {
        //         $validationErrors[] = 'آمپر باطری فرسوده الزامی است.';
        //     }
        // }
        
        if (!empty($nationalId) && !Utils::validateNationalId($nationalId)) {
            $validationErrors[] = 'کد ملی وارد شده معتبر نیست.';
        }
        
        if (!empty($validationErrors)) {
            // فقط لاگ کردن خطاها، بدون نمایش alert
            Utils::logSystem("Validation errors: " . implode(', ', $validationErrors), 'warning');
            // نمایش خطاها به کاربر
            $alert = Utils::createAlert(implode('<br>', $validationErrors), 'danger');
        }
        
        // همیشه سعی در ثبت فاکتور (حتی با validation errors)
        if (true) {
            // همیشه سعی در ثبت فاکتور
            $db->beginTransaction();
            try {
            $db->query("
                    INSERT INTO customers (
                        name, phone, national_id, birth_date, address,
                        purchase_date, warranty_date, referrer_id, referrer_name, organization_id,
                        invoice_number, new_battery_ampere, new_battery_type, battery_serial_number,
                        used_battery_ampere, used_battery_type, used_battery_desc, used_battery_received,
                        total_amount, discount_amount, payment_cash, payment_card, payment_check,
                        notes, payment_credit, credit_due_date, credit_notes,
                        check_1_amount, check_1_bank_name, check_1_branch_code, check_1_received_date,
                        check_1_due_date, check_1_serial_number, check_1_sayadi_id, check_1_account_number,
                        check_2_amount, check_2_bank_name, check_2_branch_code, check_2_received_date,
                        check_2_due_date, check_2_serial_number, check_2_sayadi_id, check_2_account_number,
                        check_3_amount, check_3_bank_name, check_3_branch_code, check_3_received_date,
                        check_3_due_date, check_3_serial_number, check_3_sayadi_id, check_3_account_number,
                        check_4_amount, check_4_bank_name, check_4_branch_code, check_4_received_date,
                        check_4_due_date, check_4_serial_number, check_4_sayadi_id, check_4_account_number,
                        check_5_amount, check_5_bank_name, check_5_branch_code, check_5_received_date,
                        check_5_due_date, check_5_serial_number, check_5_sayadi_id, check_5_account_number
                    )
                    VALUES (
                        :name, :phone, :nationalId, :birthDate, :address,
                        :purchaseDate, :warrantyDate, :referrerId, :referrerName, :organizationId,
                        :invoiceNumber, :new_battery_ampere, :new_battery_type, :battery_serial_number,
                        :used_battery_ampere, :used_battery_type, :used_battery_desc, :used_battery_received,
                        :total_amount, :discount_amount, :payment_cash, :payment_card, :payment_check,
                        :notes, :payment_credit, :credit_due_date, :credit_notes,
                        :check_1_amount, :check_1_bank_name, :check_1_branch_code, :check_1_received_date,
                        :check_1_due_date, :check_1_serial_number, :check_1_sayadi_id, :check_1_account_number,
                        :check_2_amount, :check_2_bank_name, :check_2_branch_code, :check_2_received_date,
                        :check_2_due_date, :check_2_serial_number, :check_2_sayadi_id, :check_2_account_number,
                        :check_3_amount, :check_3_bank_name, :check_3_branch_code, :check_3_received_date,
                        :check_3_due_date, :check_3_serial_number, :check_3_sayadi_id, :check_3_account_number,
                        :check_4_amount, :check_4_bank_name, :check_4_branch_code, :check_4_received_date,
                        :check_4_due_date, :check_4_serial_number, :check_4_sayadi_id, :check_4_account_number,
                        :check_5_amount, :check_5_bank_name, :check_5_branch_code, :check_5_received_date,
                        :check_5_due_date, :check_5_serial_number, :check_5_sayadi_id, :check_5_account_number
                    )
                ", $params);
                
                $lastCustomerId = $db->lastInsertId();

                // به‌روزرسانی تعداد معرفی‌های معرف (اگر معرف وجود دارد)
                // محاسبه تعداد محصولات (برای فایل‌های قدیمی که از items استفاده نمی‌کنند، 1 در نظر می‌گیریم)
                $productCount = 1; // پیش‌فرض برای فایل‌های قدیمی
                if (!empty($params['referrerId'])) {
                    try {
                        $db->query("
                            UPDATE referrers 
                            SET total_referrals = total_referrals + :productCount 
                            WHERE id = :referrerId
                        ", [
                            'productCount' => $productCount,
                            'referrerId' => $params['referrerId']
                        ]);
                        
                        Utils::logSystem(
                            "تعداد معرفی‌های معرف {$params['referrerName']} (ID: {$params['referrerId']}) به تعداد {$productCount} به‌روزرسانی شد",
                            'info',
                            isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null
                        );
                    } catch (Exception $e) {
                        Utils::logSystem(
                            "خطا در به‌روزرسانی تعداد معرفی‌های معرف: " . $e->getMessage(),
                            'error',
                            isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null
                        );
                    }
                }
                
                // صفر کردن بستانکار مشتری اگر استفاده شده
                if ($useCreditor && $creditorAmount > 0) {
                    try {
                        $db->query("UPDATE customers SET creditor_amount = 0 WHERE phone = :phone", ['phone' => $params['phone']]);
                        Utils::logSystem(
                            "بستانکار مشتری {$params['phone']} صفر شد. مبلغ استفاده شده: " . number_format($creditorAmount) . " ریال",
                            'info',
                            isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null
                        );
                    } catch (Exception $e) {
                        Utils::logSystem(
                            "خطا در صفر کردن بستانکار: " . $e->getMessage(),
                            'error',
                            isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null
                        );
                    }
                }

                $db->commit();
                
                
                redirect('dashboard.php');

            } catch (PDOException $e) {
                $db->rollback();
                Utils::logSystem("Database error on adding customer: " . $e->getMessage(), 'error', isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null);
                $alert = Utils::createAlert('خطا در ثبت اطلاعات در پایگاه داده. جزئیات خطا برای بررسی بیشتر ثبت شد.', 'danger');
            }
        }
        }
    }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_customer'])) {
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $alert = Utils::createAlert('🔒 خطای امنیتی!', 'danger');
    } else {
        $customerId = (int)$_POST['customer_id'];
        $name = Utils::sanitize(isset($_POST['name']) ? $_POST['name'] : '');
        $phone = Utils::sanitize(isset($_POST['phone']) ? $_POST['phone'] : '');
        $nationalId = Utils::sanitize(isset($_POST['national_id']) ? $_POST['national_id'] : '');
        
        // اعتبارسنجی ورودی‌ها
        $validationErrors = [];
        
        if (empty($name) || $customerId <= 0) {
            $validationErrors[] = 'نام و نام خانوادگی الزامی است.';
        }
        
        if (empty($phone)) {
            $validationErrors[] = 'شماره تماس الزامی است.';
        } elseif (!Utils::validatePhone($phone)) {
            $validationErrors[] = 'شماره تماس باید با 09 شروع شده و 11 رقم باشد.';
        }
        
        // فعال کردن validation برای فیلدهای باطری نو
        if (empty($params['new_battery_ampere']) || trim($params['new_battery_ampere']) === '') {
            $validationErrors[] = 'آمپر باطری نو الزامی است.';
        }
        
        if (empty($params['new_battery_type']) || trim($params['new_battery_type']) === '') {
            $validationErrors[] = 'نوع باطری نو الزامی است.';
        }
        
        // validation برای باطری فرسوده (همه فیلدها اختیاری هستند)
        // if (isset($_POST['used_battery_received']) && $_POST['used_battery_received'] == '1') {
        //     if (empty($params['used_battery_ampere']) || trim($params['used_battery_ampere']) === '') {
        //         $validationErrors[] = 'آمپر باطری فرسوده الزامی است.';
        //     }
        // }
        
        if (!empty($nationalId) && !Utils::validateNationalId($nationalId)) {
            $validationErrors[] = 'کد ملی وارد شده معتبر نیست.';
        }
        
        if (!empty($validationErrors)) {
            // فقط لاگ کردن خطاها، بدون نمایش alert
            Utils::logSystem("Validation errors: " . implode(', ', $validationErrors), 'warning');
            // نمایش خطاها به کاربر
            $alert = Utils::createAlert(implode('<br>', $validationErrors), 'danger');
        }
        
        // همیشه سعی در به‌روزرسانی فاکتور
        try {
                $params = buildCustomerQueryParams($_POST);
                $params['id'] = $customerId;
                
                $db->query("
                    UPDATE customers SET
                        name = :name, phone = :phone, address = :address, national_id = :nationalId,
                        invoice_number = :invoiceNumber, new_battery_ampere = :new_battery_ampere, new_battery_type = :new_battery_type, battery_serial_number = :battery_serial_number, used_battery_ampere = :used_battery_ampere, used_battery_type = :used_battery_type, used_battery_desc = :used_battery_desc, used_battery_received = :used_battery_received,
                        total_amount = :total_amount, discount_amount = :discount_amount,
                        payment_cash = :payment_cash, payment_card = :payment_card, payment_check = :payment_check, payment_credit = :payment_credit,
                        notes = :notes, birth_date = :birthDate, purchase_date = :purchaseDate, warranty_date = :warrantyDate,
                        organization_id = :organizationId, referrer_id = :referrerId, referrer_name = :referrerName,
                        credit_due_date = :credit_due_date, credit_notes = :credit_notes,
                        check_1_amount = :check_1_amount, check_1_bank_name = :check_1_bank_name, check_1_branch_code = :check_1_branch_code, check_1_received_date = :check_1_received_date, check_1_due_date = :check_1_due_date, check_1_serial_number = :check_1_serial_number, check_1_sayadi_id = :check_1_sayadi_id, check_1_account_number = :check_1_account_number,
                        check_2_amount = :check_2_amount, check_2_bank_name = :check_2_bank_name, check_2_branch_code = :check_2_branch_code, check_2_received_date = :check_2_received_date, check_2_due_date = :check_2_due_date, check_2_serial_number = :check_2_serial_number, check_2_sayadi_id = :check_2_sayadi_id, check_2_account_number = :check_2_account_number,
                        check_3_amount = :check_3_amount, check_3_bank_name = :check_3_bank_name, check_3_branch_code = :check_3_branch_code, check_3_received_date = :check_3_received_date, check_3_due_date = :check_3_due_date, check_3_serial_number = :check_3_serial_number, check_3_sayadi_id = :check_3_sayadi_id, check_3_account_number = :check_3_account_number,
                        check_4_amount = :check_4_amount, check_4_bank_name = :check_4_bank_name, check_4_branch_code = :check_4_branch_code, check_4_received_date = :check_4_received_date, check_4_due_date = :check_4_due_date, check_4_serial_number = :check_4_serial_number, check_4_sayadi_id = :check_4_sayadi_id, check_4_account_number = :check_4_account_number,
                        check_5_amount = :check_5_amount, check_5_bank_name = :check_5_bank_name, check_5_branch_code = :check_5_branch_code, check_5_received_date = :check_5_received_date, check_5_due_date = :check_5_due_date, check_5_serial_number = :check_5_serial_number, check_5_sayadi_id = :check_5_sayadi_id, check_5_account_number = :check_5_account_number
                    WHERE id = :id
                ", $params);
                
                // به‌روزرسانی تعداد معرفی‌های معرف (اگر معرف وجود دارد)
                // محاسبه تعداد محصولات (برای فایل‌های قدیمی که از items استفاده نمی‌کنند، 1 در نظر می‌گیریم)
                $productCount = 1; // پیش‌فرض برای فایل‌های قدیمی
                if (!empty($params['referrerId'])) {
                    try {
                        $db->query("
                            UPDATE referrers 
                            SET total_referrals = total_referrals + :productCount 
                            WHERE id = :referrerId
                        ", [
                            'productCount' => $productCount,
                            'referrerId' => $params['referrerId']
                        ]);
                        
                        Utils::logSystem(
                            "تعداد معرفی‌های معرف {$params['referrerName']} (ID: {$params['referrerId']}) به تعداد {$productCount} به‌روزرسانی شد",
                            'info',
                            isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null
                        );
                    } catch (Exception $e) {
                        Utils::logSystem(
                            "خطا در به‌روزرسانی تعداد معرفی‌های معرف: " . $e->getMessage(),
                            'error',
                            isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null
                        );
                    }
                }
                
                redirect('dashboard.php');
            } catch (PDOException $e) {
                Utils::logSystem("Database error on updating customer: " . $e->getMessage(), 'error', isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null);
                $alert = Utils::createAlert('❌ خطا در به‌روزرسانی اطلاعات. جزئیات خطا برای بررسی بیشتر ثبت شد.', 'danger');
            }
        }
    }

// دریافت لیست مشتریان
$search = isset($_GET['search']) ? trim(Utils::sanitize($_GET['search'])) : '';
$debtFilter = isset($_GET['debt_filter']) ? Utils::sanitize($_GET['debt_filter']) : '';
$params = [];
$searchCondition = '';
$debtCondition = '';

if (!empty($search)) {
    $searchCondition = "WHERE TRIM(c.name) LIKE :search1 OR TRIM(c.phone) LIKE :search2 OR TRIM(c.national_id) LIKE :search3 OR TRIM(c.invoice_number) LIKE :search4";
    $searchValue = "%$search%";
    $params = [
        'search1' => $searchValue,
        'search2' => $searchValue,
        'search3' => $searchValue,
        'search4' => $searchValue,
    ];
}

// فیلتر بدهکار/بستانکار
if ($debtFilter === 'has_debt') {
    $debtCondition = " AND (c.total_amount - (c.payment_cash + c.payment_card + c.payment_check)) > 0";
} elseif ($debtFilter === 'has_creditor') {
    $debtCondition = " AND (c.total_amount - (c.payment_cash + c.payment_card + c.payment_check)) < 0";
} else {
    $debtCondition = "";
}

$whereClause = $searchCondition . $debtCondition;
$db->query("SELECT c.* FROM customers c $whereClause ORDER BY c.id DESC LIMIT 20", $params);
$customers = $db->getAll();

$pageTitle = 'داشبورد مدیریت مشتریان';

// تابع کمکی برای نمایش تاریخ
function displayDate($date) {
    if (empty($date) || $date === '0000-00-00' || $date === null) {
        return '-';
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
    
    // اگر فرمت YYYY/MM/DD است، مستقیماً نمایش دهیم
    if (preg_match('/^\d{4}\/\d{2}\/\d{2}$/', $date)) {
        return $date;
    }
    
    // اگر تاریخ میلادی است، تبدیل کنیم
    return JalaliDate::toJalali($date);
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/toastify-js/src/toastify.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('css/style.css'); ?>?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="<?php echo asset('css/sidebar-styles.css'); ?>?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="<?php echo asset('css/space-optimization.css'); ?>?v=<?php echo time(); ?>">
    <style>
        .stats-card .stats-icon-wrapper { width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-left: 1rem; color: #fff; font-size: 1.5rem; }
        .stats-card .bg-primary { background-color: #007bff !important; }
        .stats-card .bg-success { background-color: #28a745 !important; }
        .stats-card .bg-info { background-color: #17a2b8 !important; }
        .stats-card .bg-warning { background-color: #ffc107 !important; }
        .badge-danger { color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; }
        .badge-success { color: #155724; background-color: #d4edda; border: 1px solid #c3e6cb; }
        .badge-warning { color: #856404; background-color: #fff3cd; border: 1px solid #ffeeba; }
        /* حذف شد - از custom-modal-overlay استفاده می‌شود */
        .form-section { background-color: #f8f9fa; border: 1px solid #dee2e6; border-radius: 0.3rem; padding: 1.5rem 2rem; margin-bottom: 2rem; }
        .form-section h5 { margin-top: 0; margin-bottom: 1.5rem; padding-bottom: 0.75rem; border-bottom: 1px solid #e0e0e0; }
        .form-group { margin-bottom: 1.25rem; }
        .is-invalid { border-color: #dc3545 !important; }
        .invalid-feedback { color: #dc3545; font-size: 0.875em; margin-top: 0.25rem; display: none; }
        .is-invalid + .invalid-feedback { display: block; }
        .search-results-container { position: relative; }
        .referrer-results { position: absolute; top: 100%; left: 0; right: 0; background: #fff; border: 1px solid #ccc; border-radius: 0 0 5px 5px; z-index: 1000; max-height: 200px; overflow-y: auto; }
        .referrer-results .result-item { padding: 10px; cursor: pointer; }
        .referrer-results .result-item:hover { background-color: #f0f0f0; }
        .payment-method-selector { display: flex; gap: 10px; margin-bottom: 1.5rem; }
        .payment-method-selector .btn { flex-grow: 1; }
        .payment-section { display: none; padding: 1.5rem; border: 1px solid #dee2e6; border-radius: 0.3rem; background-color: #fff; }
        .modal .modal-body { padding: 2rem; }
        .form-section { padding: 2.5rem; margin-top: 1.5rem; margin-bottom: 2.5rem; }
        .check-item { background-color: #f7f9fc; border: 1px solid #e1e6ef; border-radius: 5px; padding: 1.5rem; margin-bottom: 1.5rem; position: relative; }
        .check-item h6 { color: #333; border-bottom: 1px solid #ddd; padding-bottom: 0.5rem; margin-bottom: 1rem; }
        .payment-details-list { font-size: 0.85em; list-style: none; padding: 0; margin: 0; }
        .payment-details-list li { margin-bottom: 4px; }
    </style>
</head>
<body>
    <div class="layout-wrapper">
        <?php renderSidebar('dashboard'); ?>
        <main class="main-content">
            <header class="topbar">
                <h1 class="page-title"><?php echo $pageTitle; ?></h1>
                <div class="user-profile"><span><?php echo htmlspecialchars(isset($_SESSION['name']) ? $_SESSION['name'] : ''); ?></span><i class="fa-solid fa-user-circle"></i></div>
            </header>
            <div class="content-wrapper">
                <div id="notification-area"></div>
                <!-- Dashboard Statistics -->
                <div class="dashboard-stats">
                    <div class="stats-card">
                        <div class="stats-icon-wrapper bg-primary">
                            <i class="fa-solid fa-users"></i>
                        </div>
                        <div class="stats-content">
                            <div class="stats-title">تعداد کل مشتریان</div>
                            <div class="stats-value"><?php echo number_format($totalCustomers); ?></div>
                        </div>
                    </div>
                    <div class="stats-card">
                        <div class="stats-icon-wrapper bg-success">
                            <i class="fa-solid fa-user-plus"></i>
                        </div>
                        <div class="stats-content">
                            <div class="stats-title">مشتریان جدید (ماه اخیر)</div>
                            <div class="stats-value"><?php echo number_format($newCustomersThisMonth); ?></div>
                        </div>
                    </div>
                    <div class="stats-card">
                        <div class="stats-icon-wrapper bg-info">
                            <i class="fa-solid fa-user-tag"></i>
                        </div>
                        <div class="stats-content">
                            <div class="stats-title">تعداد کل معرف‌ها</div>
                            <div class="stats-value"><?php echo number_format($referrerCount); ?></div>
                        </div>
                    </div>
                    <div class="stats-card">
                        <div class="stats-icon-wrapper bg-warning">
                            <i class="fa-solid fa-comment-dots"></i>
                        </div>
                        <div class="stats-content">
                            <div class="stats-title">پیام‌های ارسال شده</div>
                            <div class="stats-value"><?php echo number_format($totalMessagesSent); ?></div>
                        </div>
                    </div>
                </div>
                
                <!-- Operational Buttons -->
                <div class="operational-buttons">
                    <a href="invoice_new.php" class="btn btn-primary">
                        <i class="fa-solid fa-plus"></i>
                        افزودن فاکتور جدید
                    </a>
                    <a href="invoice_new.php" class="btn btn-info">
                        <i class="fa-solid fa-file-invoice"></i>
                        ثبت فاکتور
                    </a>
                    <button class="btn btn-success" onclick="showModal('import-csv-modal')">
                        <i class="fa-solid fa-file-csv"></i>
                        وارد کردن از CSV
                    </button>
                    <button class="btn btn-info" onclick="exportToCSV()">
                        <i class="fa-solid fa-file-download"></i>
                        خروجی CSV
                    </button>
                </div>

                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" action="dashboard.php">
                            <div class="row">
                                <div class="col-12 col-md-8">
                                    <div class="input-group">
                                        <input type="text" name="search" class="form-control" placeholder="جستجو بر اساس نام، شماره تماس، کد ملی یا شماره فاکتور..." value="<?php echo htmlspecialchars($search); ?>">
                                        <div class="input-group-append">
                                            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-search"></i></button>
                                        </div>
                                    </div>
                                </div>
                                <!-- فیلتر بدهکار/بستانکار حذف شد -->
                            </div>
                        </form>
                    </div>
                </div>
                
                <div class="card">
                    <div class="card-header"><h3 class="card-title mb-0"><i class="fa-solid fa-receipt mr-2"></i>آخرین فاکتورهای ثبت شده</h3></div>
                    <div class="card-body">
                        <div class="table-container">
                            <table class="table table-striped table-hover">
                                <thead><tr><th>مشتری</th><th>شماره تماس</th><th>شماره فاکتور</th><th>تاریخ خرید</th><th>مبلغ کل</th><th>بدهی</th><th>باطری نو</th><th>سریال باطری</th><th>باطری فرسوده</th><th>روش پرداخت و توضیحات</th><th>تاریخ گارانتی</th><th>عملیات</th></tr></thead>
                                <tbody>
                                    <?php if (count($customers) > 0): foreach ($customers as $customer): ?>
                                    <tr>
                                        <td><?php echo Utils::sanitize($customer['name']); ?></td>
                                        <td><?php echo Utils::sanitize($customer['phone']); ?></td>
                                        <td>
                                            <?php
                                                $inv_num = (int)$customer['invoice_number'];
                                                if ($inv_num < 100) {
                                                    echo str_pad($inv_num, 2, '0', STR_PAD_LEFT);
                                                } else {
                                                    echo '0' . $inv_num;
                                                }
                                            ?>
                                        </td>
                                        <td><?php echo displayDate($customer['purchase_date']); ?></td>
                                        <td><?php echo number_format($customer['total_amount']); ?> ریال</td>
                                        <td>
                                            <?php 
                                            $totalAmount = (int)($customer['total_amount'] ?? 0);
                                            $totalPaid = (int)($customer['payment_cash'] ?? 0) + (int)($customer['payment_card'] ?? 0) + (int)($customer['payment_check'] ?? 0);
                                            $remaining = $totalAmount - $totalPaid;
                                            
                                            if ($remaining > 0): ?>
                                                <span class="badge badge-danger">بدهکار: <?php echo number_format($remaining); ?> ریال</span>
                                            <?php elseif ($remaining < 0): ?>
                                                <span class="badge badge-success">بستانکار: <?php echo number_format(abs($remaining)); ?> ریال</span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary">تسویه شده</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($customer['new_battery_type']) || !empty($customer['new_battery_ampere'])): ?>
                                                <small>
                                                    <?php if (!empty($customer['new_battery_type'])): ?>
                                                        <strong>نوع:</strong> <?php echo Utils::sanitize($customer['new_battery_type']); ?><br>
                                                    <?php endif; ?>
                                                    <?php if (!empty($customer['new_battery_ampere'])): ?>
                                                        <strong>آمپر:</strong> <?php echo Utils::sanitize($customer['new_battery_ampere']); ?>
                                                    <?php endif; ?>
                                                </small>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($customer['battery_serial_number'])): ?>
                                                <strong><?php echo Utils::sanitize($customer['battery_serial_number']); ?></strong>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($customer['used_battery_received']) && $customer['used_battery_received'] == '1'): ?>
                                                <small>
                                                    <?php if (!empty($customer['used_battery_type'])): ?>
                                                        <strong>نوع:</strong> <?php echo Utils::sanitize($customer['used_battery_type']); ?><br>
                                                    <?php endif; ?>
                                                    <?php if (!empty($customer['used_battery_ampere'])): ?>
                                                        <strong>آمپر:</strong> <?php echo Utils::sanitize($customer['used_battery_ampere']); ?><br>
                                                    <?php endif; ?>
                                                    <?php if (!empty($customer['used_battery_desc'])): ?>
                                                        <strong>شرح:</strong> <?php echo Utils::sanitize($customer['used_battery_desc']); ?>
                                                    <?php endif; ?>
                                                </small>
                                            <?php else: ?>
                                                <span class="text-muted">تحویل نشد</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                                $paymentDetails = [];
                                                if (!empty($customer['payment_cash']) && $customer['payment_cash'] > 0) $paymentDetails[] = '<strong>نقدی:</strong> ' . number_format($customer['payment_cash']);
                                                if (!empty($customer['payment_card']) && $customer['payment_card'] > 0) $paymentDetails[] = '<strong>کارت:</strong> ' . number_format($customer['payment_card']);
                                                if (!empty($customer['payment_check']) && $customer['payment_check'] > 0) $paymentDetails[] = '<strong>چک:</strong> ' . number_format($customer['payment_check']);
                                                if (!empty($customer['notes'])) $paymentDetails[] = '<strong>یادداشت:</strong> ' . Utils::sanitize($customer['notes']);
                                                if (!empty($customer['credit_notes'])) $paymentDetails[] = '<strong>نسیه:</strong> ' . Utils::sanitize($customer['credit_notes']);
                                                
                                                if (empty($paymentDetails)) {
                                                    echo '-';
                                                } else {
                                                    echo '<ul class="payment-details-list">';
                                                    foreach($paymentDetails as $detail) {
                                                        echo '<li>' . $detail . '</li>';
                                                    }
                                                    echo '</ul>';
                                                }
                                            ?>
                                        </td>
                                        <td><?php echo displayDate($customer['warranty_date']); ?></td>
                                        <td>
                                            <a href="admin/invoice_edit.php?customer_id=<?php echo $customer['id']; ?>" class="btn btn-sm btn-outline-primary" title="ویرایش"><i class="fa-solid fa-edit"></i></a>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('آیا از حذف این فاکتور مطمئن هستید؟');">
                                                <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                                                <input type="hidden" name="customer_id" value="<?php echo $customer['id']; ?>">
                                                <button type="submit" name="delete_customer" class="btn btn-sm btn-outline-danger" title="حذف"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                            <?php if ((isset($customer['payment_credit']) ? $customer['payment_credit'] : 0) > 0): ?>
                                            <form method="POST" style="display:inline;" onsubmit="return confirm('آیا از تسویه حساب این مشتری مطمئن هستید؟');">
                                                <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                                                <input type="hidden" name="customer_id" value="<?php echo $customer['id']; ?>">
                                                <button type="submit" name="settle_credit" class="btn btn-sm btn-success" title="تسویه حساب"><i class="fa-solid fa-check"></i></button>
                                            </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; else: ?>
                                    <tr><td colspan="12" class="text-center">هیچ مشتری یافت نشد.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Add/Edit Customer Modals -->
    <?php foreach (['add', 'edit'] as $type): ?>
    <div id="<?php echo $type; ?>-customer-modal" class="custom-modal-overlay">
        <div class="modal modal-lg custom-modal-dialog">
            <div class="modal-header">
                <h3 class="modal-title"><?php echo $type === 'add' ? 'افزودن' : 'ویرایش'; ?> فاکتور</h3>
                <button type="button" class="modal-close" onclick="hideModal('<?php echo $type; ?>-customer-modal')">&times;</button>
            </div>
            <div class="modal-body">
                <form id="<?php echo $type; ?>-customer-form" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                    <input type="hidden" name="<?php echo $type === 'add' ? 'add_customer' : 'update_customer'; ?>" value="1">
                    <input type="hidden" name="customer_id" value="">
                    <input type="hidden" name="referrer_id" value="">
                    
                    <div class="form-section">
                        <h5><i class="fa-solid fa-user-circle text-primary mr-2"></i>۱. اطلاعات مشتری</h5>
                        <div class="row">
                            <div class="col-12 col-md-6 form-group phone-autocomplete-container">
                                <label>شماره تماس <span class="text-danger">*</span></label>
                                <!-- Input مخفی برای جلوگیری از autocomplete -->
                                <input type="text" style="display: none;" autocomplete="off">
                                <input type="tel" name="phone" class="form-control" required id="<?php echo $type; ?>-phone-input" autocomplete="new-password" autocorrect="off" autocapitalize="off" spellcheck="false" data-form-type="<?php echo $type; ?>" placeholder="09123456789">
                                <div class="invalid-feedback">لطفا شماره تماس را وارد کنید.</div>
                                <div class="phone-suggestions" id="<?php echo $type; ?>-phone-suggestions"></div>
                            </div>
                            <div class="col-12 col-md-6 form-group">
                                <label>نام و نام خانوادگی <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control" required>
                                <div class="invalid-feedback">لطفا نام و نام خانوادگی را وارد کنید.</div>
                            </div>
                            <div class="col-12 col-md-6 form-group"><label>کد ملی</label><input type="text" name="national_id" class="form-control"></div>
                            <div class="col-12 col-md-6 form-group"><label>تاریخ تولد</label><input type="text" name="birth_date" class="form-control date-picker" placeholder="سال/ماه/روز"></div>
                            <div class="col-12 form-group"><label>آدرس</label><textarea name="address" class="form-control" rows="2"></textarea></div>
                            <div class="col-12 col-md-6 form-group">
                                <label>ارگان</label>
                                <select name="organization_id" class="form-control">
                                    <option value="">-- انتخاب کنید --</option>
                                    <?php if (!empty($organizations)): ?>
                                        <?php foreach ($organizations as $org): ?>
                                            <option value="<?php echo $org['id']; ?>"><?php echo htmlspecialchars($org['name']); ?></option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-6 form-group search-results-container">
                                <label>اطلاعات معرف (نام, کد ملی یا شماره)</label>
                                <div class="input-group">
                                    <input type="text" name="referrer_info" class="form-control" autocomplete="off" placeholder="برای جستجوی معرف تایپ کنید...">
                                    <div class="input-group-append">
                                        <button type="button" class="btn btn-sm btn-success" onclick="openQuickReferrerModal('<?php echo $type; ?>')" title="افزودن معرف جدید">
                                            <i class="fa-solid fa-plus"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="referrer-results"></div>
                                <input type="hidden" name="referrer_id" value="">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-section">
                        <h5><i class="fa-solid fa-file-invoice text-primary mr-2"></i>۲. اطلاعات فاکتور</h5>
                        <div class="row">
                            <div class="col-12 col-md-4 form-group"><label>شماره فاکتور</label><input type="text" name="invoice_number" class="form-control" value="<?php echo $type === 'add' ? $newInvoiceNumber : ''; ?>" readonly></div>
                            <div class="col-12 col-md-4 form-group">
                                <label>تاریخ خرید <span class="text-danger">*</span></label>
                                <input type="text" name="purchase_date" class="form-control date-picker" value="<?php echo JalaliDate::today('Y/m/d'); ?>" required placeholder="سال/ماه/روز">
                                <div class="invalid-feedback">لطفا تاریخ خرید را وارد کنید.</div>
                            </div>
                            <div class="col-12 col-md-4 form-group">
                                <label>تاریخ گارانتی</label>
                                <input type="text" name="warranty_date" class="form-control date-picker" value="" placeholder="سال/ماه/روز">
                            </div>
                            <div class="col-12 col-md-4 form-group"><label>آمپر باطری نو <span class="text-danger">*</span></label><input type="text" name="new_battery_ampere" class="form-control" required><div class="invalid-feedback" style="display: none;">لطفا آمپر باطری نو را وارد کنید.</div></div>
                            <div class="col-12 col-md-4 form-group"><label>نوع باطری <span class="text-danger">*</span></label><input type="text" name="new_battery_type" class="form-control" placeholder="مثال: P-GENERIC" required><div class="invalid-feedback" style="display: none;">لطفا نوع باطری را وارد کنید.</div></div>
                            <div class="col-12 col-md-4 form-group"><label>سریال باطری</label><input type="text" name="battery_serial_number" class="form-control"></div>
                            <div class="col-12 col-md-4 form-group">
                                <label>باطری فرسوده دریافت شد؟</label>
                                <div id="used-battery-radios">
                                    <label><input type="radio" name="used_battery_received" value="1"> بله</label>
                                    <label class="mr-3"><input type="radio" name="used_battery_received" value="0" checked> خیر</label>
                                </div>
                            </div>
                            <div class="col-12 col-md-4 form-group" id="<?php echo $type; ?>-used-battery-amp-group" style="display: none;"><label>آمپر باطری فرسوده</label><input type="text" name="used_battery_ampere" class="form-control" placeholder="مثال: 60"><div class="invalid-feedback" style="display: none;">لطفا آمپر باطری فرسوده را وارد کنید.</div></div>
                            <div class="col-12 col-md-4 form-group" id="<?php echo $type; ?>-used-battery-type-group" style="display: none;"><label>نوع باطری فرسوده</label><input type="text" name="used_battery_type" class="form-control" placeholder="مثال: P-GENERIC"></div>
                            <div class="col-12 form-group" id="<?php echo $type; ?>-used-battery-desc-group" style="display: none;"><label>شرح باطری فرسوده</label><input type="text" name="used_battery_desc" class="form-control"></div>
                        </div>
                    </div>
                    
                    <div class="form-section">
                        <h5><i class="fa-solid fa-money-bill-wave text-primary mr-2"></i>۳. اطلاعات پرداخت</h5>
                        <div class="row">
                             <div class="col-12 col-md-6 form-group">
                                 <label>مبلغ کل (ریال) <span class="text-danger">*</span></label>
                                 <input type="text" name="total_amount" class="form-control price-format" value="0" placeholder="0" required>
                                 <div class="invalid-feedback">لطفا مبلغ کل را وارد کنید.</div>
                             </div>
                             <div class="col-12 col-md-6 form-group"><label>تخفیف (ریال)</label><input type="text" name="discount_amount" class="form-control price-format" value="0" placeholder="0"></div>
                        </div>
                        
                        <div style="background-color: #e9ecef; padding: 1rem; border-radius: 0.3rem;" class="mb-4 text-center">
                            <div class="row">
                                <div class="col-md-3"><strong>مبلغ نهایی:</strong><br><span id="<?php echo $type; ?>-final-amount" class="text-success h5 mb-0">0 ریال</span></div>
                                <div class="col-md-3"><strong>مجموع پرداختی:</strong><br><span id="<?php echo $type; ?>-total-paid" class="h5 mb-0">0 ریال</span></div>
                                <div class="col-md-3"><strong>مانده:</strong><br><span id="<?php echo $type; ?>-remaining-amount" class="text-danger h5 mb-0">0 ریال</span></div>
                                <div class="col-md-3"><strong>وضعیت مالی:</strong><br><span id="<?php echo $type; ?>-customer-status" class="h6 mb-0">-</span></div>
                            </div>
                        </div>
                        
                        <!-- وضعیت مالی مشتری -->
                        <div id="<?php echo $type; ?>-financial-status" class="alert alert-info mt-3" style="border-radius: 8px; border: 1px solid rgb(209, 236, 241); display: none;">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <strong>وضعیت:</strong> <span id="<?php echo $type; ?>-financial-status-type" class="fw-bold">-</span>
                                </div>
                                <div>
                                    <strong>مبلغ:</strong> <span id="<?php echo $type; ?>-financial-status-amount" class="fw-bold">0 ریال</span>
                                </div>
                            </div>
                            <div class="mt-2">
                                <button type="button" class="btn btn-primary btn-sm" id="<?php echo $type; ?>-settlement-btn" onclick="settleFinancialStatus('<?php echo $type; ?>')">
                                    <i class="fa-solid fa-check"></i> تسویه
                                </button>
                            </div>
                        </div>
                        
                        <!-- گزینه استفاده از بستانکار -->
                        <div id="<?php echo $type; ?>-creditor-section" class="alert alert-info" style="display: none;">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="<?php echo $type; ?>-use-creditor" name="use_creditor">
                                <label class="form-check-label" for="<?php echo $type; ?>-use-creditor">
                                    <strong>استفاده از بستانکار</strong>
                                </label>
                            </div>
                            <div id="<?php echo $type; ?>-creditor-info" class="mt-2" style="display: none;">
                                <small class="text-muted">
                                    مشتری مبلغ <span id="<?php echo $type; ?>-creditor-amount">0</span> ریال بستانکار دارد.
                                    آیا می‌خواهید از این مبلغ کم شود؟
                                </small>
                            </div>
                        </div>
                        
                        <hr>
                        <h6>روش‌های پرداخت (برای افزودن مبلغ کلیک کنید)</h6>
                        <div class="payment-method-selector">
                            <button type="button" class="btn btn-outline-success" onclick="togglePaymentSection('<?php echo $type; ?>-cash-section', this)"><i class="fa-solid fa-money-bill-wave mr-2"></i>نقدی</button>
                            <button type="button" class="btn btn-outline-primary" onclick="togglePaymentSection('<?php echo $type; ?>-card-section', this)"><i class="fa-solid fa-credit-card mr-2"></i>کارتخوان</button>
                            <button type="button" class="btn btn-outline-info" onclick="togglePaymentSection('<?php echo $type; ?>-check-section', this)"><i class="fa-solid fa-money-check-alt mr-2"></i>چک</button>
                            <button type="button" class="btn btn-outline-danger" onclick="togglePaymentSection('<?php echo $type; ?>-credit-section', this)"><i class="fa-solid fa-calendar-alt mr-2"></i>نسیه</button>
                        </div>

                        <div id="<?php echo $type; ?>-cash-section" class="payment-section">
                            <h6>پرداخت نقدی</h6>
                            <div class="form-group"><label>مبلغ نقدی (ریال)</label><input type="text" name="payment_cash" class="form-control price-format" value="0"></div>
                        </div>

                        <div id="<?php echo $type; ?>-card-section" class="payment-section">
                            <h6>پرداخت با کارت</h6>
                            <div class="form-group"><label>مبلغ کارت (ریال)</label><input type="text" name="payment_card" class="form-control price-format" value="0"></div>
                        </div>
                        
                        <div id="<?php echo $type; ?>-check-section" class="payment-section">
                             <div class="d-flex justify-content-between align-items-center mb-3">
                                 <h6>اطلاعات چک</h6>
                                 <button type="button" class="btn btn-sm btn-success" onclick="addCheckField('<?php echo $type; ?>')">افزودن چک جدید</button>
                             </div>
                            <div id="<?php echo $type; ?>-check-container"></div>
                        </div>

                        <div id="<?php echo $type; ?>-credit-section" class="payment-section">
                            <h6>جزئیات نسیه</h6>
                            <div class="row">
                                <div class="col-12 col-md-6 form-group"><label>مبلغ بدهی (محاسبه خودکار)</label><input type="text" name="payment_credit" class="form-control price-format" readonly></div>
                                <div class="col-12 col-md-6 form-group"><label>تاریخ تسویه</label><input type="text" name="credit_due_date" class="form-control date-picker" placeholder="سال/ماه/روز"></div>
                                <div class="col-12 form-group"><label>توضیحات نسیه</label><textarea name="credit_notes" class="form-control" rows="3"></textarea></div>
                            </div>
                        </div>
                         <div class="col-12 form-group"><label>یادداشت کلی فاکتور</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
                    </div>

                    <div class="form-group mt-4 text-center">
                        <button type="submit" class="btn btn-primary btn-lg px-5"><?php echo $type === 'add' ? 'ثبت فاکتور' : 'ذخیره تغییرات'; ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    

    <!-- Modals -->
    <!-- مودال سریع افزودن معرف -->
    <div id="quick-referrer-modal" class="custom-modal-overlay" style="display: none;">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fa-solid fa-user-plus text-success"></i> افزودن معرف جدید</h3>
                <button type="button" class="modal-close" onclick="hideQuickReferrerModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="quick-referrer-form">
                    <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                    <input type="hidden" name="register_referrer" value="1">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>نام و نام خانوادگی <span class="text-danger">*</span></label>
                            <input type="text" name="referrer_name" class="form-control" required placeholder="نام کامل معرف">
                            <div class="invalid-feedback">نام معرف الزامی است.</div>
                        </div>
                        <div class="col-md-6 form-group">
                            <label>شماره تماس <span class="text-danger">*</span></label>
                            <input type="text" name="referrer_phone" class="form-control" required placeholder="09xxxxxxxxx">
                            <div class="invalid-feedback">شماره تماس معتبر وارد کنید.</div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>کد ملی (اختیاری)</label>
                            <input type="text" name="referrer_national_id" class="form-control" placeholder="کد ملی معرف">
                        </div>
                    </div>
                    <div class="alert alert-info">
                        <i class="fa-solid fa-info-circle"></i>
                        بعد از ثبت، معرف خودکار در فاکتور انتخاب می‌شود.
                    </div>
                    <div class="text-center">
                        <small class="text-muted">برای جستجوی معرف‌ها، حداقل 2 حرف وارد کنید</small>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="hideQuickReferrerModal()">
                    <i class="fa-solid fa-times"></i> انصراف
                </button>
                <button type="button" class="btn btn-success" onclick="submitQuickReferrer()">
                    <i class="fa-solid fa-paper-plane"></i> ثبت معرف
                </button>
            </div>
        </div>
    </div>

    <div id="add-new-referrer-modal" class="custom-modal-overlay"><div class="modal"><div class="modal-header"><h3 class="modal-title">افزودن معرف جدید</h3><button type="button" class="modal-close" onclick="hideModal('add-new-referrer-modal')">&times;</button></div><div class="modal-body"><form id="add-new-referrer-form" onsubmit="return false;"><input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>"><div class="form-group"><label>نام و نام خانوادگی <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required><div class="invalid-feedback">نام معرف الزامی است.</div></div><div class="form-group"><label>شماره تماس</label><input type="text" name="phone" class="form-control"></div><div class="form-group"><label>کد ملی</label><input type="text" name="national_id" class="form-control"></div></form></div><div class="modal-footer"><button type="button" class="btn btn-secondary" onclick="hideModal('add-new-referrer-modal')">انصراف</button><button type="button" class="btn btn-primary" onclick="saveNewReferrer()">ثبت معرف</button></div></div></div>
    <div id="import-csv-modal" class="custom-modal-overlay"><div class="modal"><div class="modal-header"><h3 class="modal-title">وارد کردن از فایل CSV</h3><button type="button" class="modal-close" onclick="hideModal('import-csv-modal')">&times;</button></div><div class="modal-body"><form id="import-csv-form" enctype="multipart/form-data"><div class="form-group"><label for="csv-file">فایل CSV را انتخاب کنید</label><input type="file" id="csv-file" name="csv_file" class="form-control" accept=".csv" required></div><div class="alert alert-info"><p><strong>توجه:</strong> ستون‌های فایل CSV باید به ترتیب زیر باشند:</p><small>نام, شماره تماس, تاریخ خرید (مثال: 1403/01/15), آمپر باطری, نوع باطری</small></div></form></div><div class="modal-footer"><button type="button" class="btn btn-secondary" onclick="hideModal('import-csv-modal')">انصراف</button><button type="button" class="btn btn-primary" onclick="uploadCSV()">بارگذاری</button></div></div></div>

    <script src="<?php echo asset('js/script.js'); ?>?v=<?php echo time(); ?>"></script>
    <script src="<?php echo asset('js/sidebar-responsive.js'); ?>"></script>
    <script src="https://cdn.jsdelivr.net/npm/toastify-js"></script>
    <script>
        // تابع ویرایش مشتری
        function editCustomer(customerId) {
            console.log('Fetching customer data for ID:', customerId);
            
            // دریافت اطلاعات مشتری از سرور
            fetch('ajax/get_customer.php?id=' + customerId)
                .then(response => {
                    console.log('Response status:', response.status);
                    if (!response.ok) {
                        throw new Error('HTTP error! status: ' + response.status);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Received data:', data);
                    if (data.success) {
                        // پر کردن فرم ویرایش
                        const form = document.getElementById('edit-customer-form');
                        if (form) {
                            // پر کردن فیلدهای اصلی با بررسی وجود عنصر
                            const setValue = (selector, value) => {
                                const element = form.querySelector(selector);
                                if (element) element.value = value || '';
                            };
                            
                            setValue('input[name="customer_id"]', data.customer.id);
                            setValue('input[name="name"]', data.customer.name);
                            setValue('input[name="phone"]', data.customer.phone);
                            setValue('input[name="national_id"]', data.customer.national_id);
                            setValue('input[name="address"]', data.customer.address);
                            setValue('input[name="invoice_number"]', data.customer.invoice_number);
                            setValue('input[name="new_battery_ampere"]', data.customer.new_battery_ampere);
                            setValue('input[name="new_battery_type"]', data.customer.new_battery_type);
                            setValue('input[name="battery_serial_number"]', data.customer.battery_serial_number);
                            setValue('input[name="used_battery_ampere"]', data.customer.used_battery_ampere);
                            setValue('input[name="used_battery_type"]', data.customer.used_battery_type);
                            setValue('input[name="used_battery_desc"]', data.customer.used_battery_desc);
                            setValue('input[name="total_amount"]', data.customer.total_amount || '0');
                            setValue('input[name="discount_amount"]', data.customer.discount_amount || '0');
                            setValue('input[name="payment_cash"]', data.customer.payment_cash || '0');
                            setValue('input[name="payment_card"]', data.customer.payment_card || '0');
                            setValue('input[name="notes"]', data.customer.notes);
                            
                            // تنظیم فیلدهای چک
                            const checkContainer = document.getElementById('edit-check-container');
                            if (checkContainer) {
                                checkContainer.innerHTML = ''; // پاک کردن محتوای قبلی
                                
                                for (let i = 1; i <= 5; i++) {
                                    const amount = data.customer[`check_${i}_amount`] || '0';
                                    if (amount && amount !== '0') {
                                        // افزودن فیلد چک
                                        addCheckField('edit');
                                        
                                        // پر کردن اطلاعات چک
                                        setTimeout(() => {
                                            const checkFields = checkContainer.querySelectorAll('.check-field');
                                            const lastCheckField = checkFields[checkFields.length - 1];
                                            if (lastCheckField) {
                                                lastCheckField.querySelector(`input[name="check_${i}_amount"]`).value = amount;
                                                lastCheckField.querySelector(`input[name="check_${i}_bank_name"]`).value = data.customer[`check_${i}_bank_name`] || '';
                                                lastCheckField.querySelector(`input[name="check_${i}_branch_code"]`).value = data.customer[`check_${i}_branch_code`] || '';
                                                lastCheckField.querySelector(`input[name="check_${i}_received_date"]`).value = data.customer[`check_${i}_received_date_jalali`] || '';
                                                lastCheckField.querySelector(`input[name="check_${i}_due_date"]`).value = data.customer[`check_${i}_due_date_jalali`] || '';
                                                lastCheckField.querySelector(`input[name="check_${i}_serial_number"]`).value = data.customer[`check_${i}_serial_number`] || '';
                                                lastCheckField.querySelector(`input[name="check_${i}_sayadi_id"]`).value = data.customer[`check_${i}_sayadi_id`] || '';
                                                lastCheckField.querySelector(`input[name="check_${i}_account_number"]`).value = data.customer[`check_${i}_account_number`] || '';
                                            }
                                        }, 50);
                                    }
                                }
                            }
                            
                            // محاسبه و نمایش مبالغ
                            setTimeout(() => {
                                calculateFinalAmounts();
                            }, 100);
                            
                            // تنظیم تاریخ‌ها (استفاده از نسخه جلالی)
                            setValue('input[name="purchase_date"]', data.customer.purchase_date_jalali);
                            setValue('input[name="warranty_date"]', data.customer.warranty_date_jalali);
                            setValue('input[name="birth_date"]', data.customer.birth_date_jalali);
                            setValue('input[name="credit_due_date"]', data.customer.credit_due_date_jalali);
                            setValue('input[name="payment_credit"]', data.customer.payment_credit || '0');
                            setValue('textarea[name="credit_notes"]', data.customer.credit_notes || '');
                            
                            // تنظیم باطری فرسوده
                            const usedBatteryYes = form.querySelector('input[name="used_battery_received"][value="1"]');
                            const usedBatteryNo = form.querySelector('input[name="used_battery_received"][value="0"]');
                            if (data.customer.used_battery_received && data.customer.used_battery_received == '1' && usedBatteryYes) {
                                usedBatteryYes.checked = true;
                                // نمایش فیلدهای باطری فرسوده
                                setTimeout(() => {
                                    const usedBatteryAmpGroup = form.querySelector('#edit-used-battery-amp-group');
                                    const usedBatteryTypeGroup = form.querySelector('#edit-used-battery-type-group');
                                    const usedBatteryDescGroup = form.querySelector('#edit-used-battery-desc-group');
                                    
                                    if (usedBatteryAmpGroup) usedBatteryAmpGroup.style.display = 'block';
                                    if (usedBatteryTypeGroup) usedBatteryTypeGroup.style.display = 'block';
                                    if (usedBatteryDescGroup) usedBatteryDescGroup.style.display = 'block';
                                }, 100);
                            } else if (usedBatteryNo) {
                                usedBatteryNo.checked = true;
                                // مخفی کردن فیلدهای باطری فرسوده
                                setTimeout(() => {
                                    const usedBatteryAmpGroup = form.querySelector('#edit-used-battery-amp-group');
                                    const usedBatteryTypeGroup = form.querySelector('#edit-used-battery-type-group');
                                    const usedBatteryDescGroup = form.querySelector('#edit-used-battery-desc-group');
                                    
                                    if (usedBatteryAmpGroup) usedBatteryAmpGroup.style.display = 'none';
                                    if (usedBatteryTypeGroup) usedBatteryTypeGroup.style.display = 'none';
                                    if (usedBatteryDescGroup) usedBatteryDescGroup.style.display = 'none';
                                    
                                    // پاک کردن مقادیر
                                    const usedBatteryAmpInput = usedBatteryAmpGroup?.querySelector('input[name="used_battery_ampere"]');
                                    const usedBatteryTypeInput = usedBatteryTypeGroup?.querySelector('input[name="used_battery_type"]');
                                    const usedBatteryDescInput = usedBatteryDescGroup?.querySelector('input[name="used_battery_desc"]');
                                    
                                    if (usedBatteryAmpInput) {
                                        usedBatteryAmpInput.required = false;
                                        usedBatteryAmpInput.value = '';
                                    }
                                    if (usedBatteryTypeInput) {
                                        usedBatteryTypeInput.required = false;
                                        usedBatteryTypeInput.value = '';
                                    }
                                    if (usedBatteryDescInput) {
                                        usedBatteryDescInput.value = '';
                                    }
                                }, 100);
                            }
                            
                            // تنظیم معرف
                            setValue('input[name="referrer_info"]', data.customer.referrer_name);
                            setValue('input[name="referrer_id"]', data.customer.referrer_id);
                            
                            // نمایش مودال
                            showModal('edit-customer-modal');
                        }
                    } else {
                        alert('خطا در دریافت اطلاعات مشتری: ' + (data.message || 'خطای نامشخص'));
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('خطا در دریافت اطلاعات مشتری');
                });
        }

        // تابع محاسبه مبالغ نهایی
        function calculateFinalAmounts() {
            const totalAmountInput = document.querySelector('input[name="total_amount"]');
            const discountInput = document.querySelector('input[name="discount_amount"]');
            const cashInput = document.querySelector('input[name="payment_cash"]');
            const cardInput = document.querySelector('input[name="payment_card"]');
            
            const totalAmount = parseFloat(totalAmountInput ? totalAmountInput.value.replace(/,/g, '') : 0) || 0;
            const discount = parseFloat(discountInput ? discountInput.value.replace(/,/g, '') : 0) || 0;
            const cash = parseFloat(cashInput ? cashInput.value.replace(/,/g, '') : 0) || 0;
            const card = parseFloat(cardInput ? cardInput.value.replace(/,/g, '') : 0) || 0;
            
            // محاسبه مجموع چک‌ها
            let checkTotal = 0;
            const checkAmountInputs = document.querySelectorAll('input[name*="check_"][name*="_amount"]');
            checkAmountInputs.forEach(input => {
                const amount = parseFloat(input.value.replace(/,/g, '') || 0);
                checkTotal += amount;
            });
            
            const finalAmount = totalAmount - discount;
            const totalPaid = cash + card + checkTotal;
            const remaining = finalAmount - totalPaid;

            // پیدا کردن تمام عناصر مبلغ نهایی
            const finalAmountElements = document.querySelectorAll('[id$="-final-amount"]');
            finalAmountElements.forEach(element => {
                element.textContent = finalAmount.toLocaleString('en-US') + ' ریال';
            });
            
            // پیدا کردن تمام عناصر مجموع پرداختی
            const totalPaidElements = document.querySelectorAll('[id$="-total-paid"]');
            totalPaidElements.forEach(element => {
                element.textContent = totalPaid.toLocaleString('en-US') + ' ریال';
            });
            
            // پیدا کردن تمام عناصر مانده
            const remainingElements = document.querySelectorAll('[id$="-remaining-amount"]');
            remainingElements.forEach(element => {
                element.textContent = remaining.toLocaleString('en-US') + ' ریال';
            });
        }

        // تابع بررسی بستانکار مشتری
        function checkCustomerCreditor(phone, formType) {
            if (!phone || phone.length < 10) {
                hideCreditorSection(formType);
                return;
            }
            
            fetch(`ajax/get_customer_creditor.php?phone=${encodeURIComponent(phone)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.creditor_amount > 0) {
                        showCreditorSection(formType, data.creditor_amount);
                    } else {
                        hideCreditorSection(formType);
                    }
                })
                .catch(error => {
                    console.error('Error checking creditor:', error);
                    hideCreditorSection(formType);
                });
        }
        
        // تابع نمایش بخش بستانکار
        function showCreditorSection(formType, creditorAmount) {
            const section = document.getElementById(`${formType}-creditor-section`);
            const info = document.getElementById(`${formType}-creditor-info`);
            const amountSpan = document.getElementById(`${formType}-creditor-amount`);
            
            if (section && info && amountSpan) {
                section.style.display = 'block';
                amountSpan.textContent = new Intl.NumberFormat('fa-IR').format(creditorAmount);
            }
        }
        
        // تابع مخفی کردن بخش بستانکار
        function hideCreditorSection(formType) {
            const section = document.getElementById(`${formType}-creditor-section`);
            const checkbox = document.getElementById(`${formType}-use-creditor`);
            
            if (section) {
                section.style.display = 'none';
            }
            if (checkbox) {
                checkbox.checked = false;
            }
        }
        
        // تابع نمایش/مخفی کردن اطلاعات بستانکار
        function toggleCreditorInfo(formType) {
            const checkbox = document.getElementById(`${formType}-use-creditor`);
            const info = document.getElementById(`${formType}-creditor-info`);
            
            if (checkbox && info) {
                info.style.display = checkbox.checked ? 'block' : 'none';
            }
        }

        // Event listener برای شماره تلفن - بررسی بستانکار
        document.addEventListener('DOMContentLoaded', function() {
            // برای فرم اضافه کردن مشتری
            const addPhoneInput = document.querySelector('#add-customer-form input[name="phone"]');
            if (addPhoneInput) {
                addPhoneInput.addEventListener('input', function() {
                    checkCustomerCreditor(this.value, 'add');
                });
            }
            
            // برای فرم ویرایش مشتری
            const editPhoneInput = document.querySelector('#edit-customer-form input[name="phone"]');
            if (editPhoneInput) {
                editPhoneInput.addEventListener('input', function() {
                    checkCustomerCreditor(this.value, 'edit');
                });
            }
            
            // Event listener برای checkbox استفاده از بستانکار
            const addCreditorCheckbox = document.querySelector('#add-use-creditor');
            if (addCreditorCheckbox) {
                addCreditorCheckbox.addEventListener('change', function() {
                    toggleCreditorInfo('add');
                });
            }
            
            const editCreditorCheckbox = document.querySelector('#edit-use-creditor');
            if (editCreditorCheckbox) {
                editCreditorCheckbox.addEventListener('change', function() {
                    toggleCreditorInfo('edit');
                });
            }
        });

        // فیلتر بدهکار/بستانکار حذف شد

        // تابع global برای تسویه وضعیت مالی مشتری
        function settleFinancialStatus(formType) {
            const debtStatus = window[`${formType}_debt_status`];
            if (debtStatus === undefined || debtStatus === 0) {
                alert('وضعیت مالی مشتری تسویه شده است');
                return;
            }
            
            // پیدا کردن فیلد مبلغ کل
            const totalAmountField = document.querySelector(`#${formType}-customer-form input[name="total_amount"]`);
            if (!totalAmountField) {
                alert('فیلد مبلغ کل پیدا نشد');
                return;
            }
            
            // دریافت مبلغ فعلی کل
            const currentTotalAmount = parseInt(totalAmountField.value.replace(/,/g, '')) || 0;
            let newTotalAmount;
            
            if (debtStatus > 0) {
                // بدهکار - اضافه کردن به مبلغ کل
                newTotalAmount = currentTotalAmount + debtStatus;
                alert(`مبلغ ${new Intl.NumberFormat('fa-IR').format(debtStatus)} ریال به مبلغ کل اضافه شد`);
            } else {
                // بستانکار - کم کردن از مبلغ کل
                const creditorAmount = Math.abs(debtStatus);
                newTotalAmount = Math.max(0, currentTotalAmount - creditorAmount);
                alert(`مبلغ ${new Intl.NumberFormat('fa-IR').format(creditorAmount)} ریال از مبلغ کل کم شد`);
            }
            
            // به‌روزرسانی مبلغ کل
            totalAmountField.value = new Intl.NumberFormat('fa-IR').format(newTotalAmount);
            
            // اجرای محاسبات مجدد
            if (window.customerFormHandler) {
                window.customerFormHandler.calculateSummary();
            }
            
            // مخفی کردن بخش وضعیت مالی
            const financialStatusDiv = document.getElementById(`${formType}-financial-status`);
            if (financialStatusDiv) {
                financialStatusDiv.style.display = 'none';
            }
            
            // به‌روزرسانی وضعیت مشتری
            if (window.customerFormHandler) {
                window.customerFormHandler.updateCustomerStatusInSummary(0);
            }
        }
        function toggleUsedBatteryFields() {
            const isReceived = document.querySelector('input[name="used_battery_received"]:checked');
            const isReceivedValue = isReceived ? isReceived.value === '1' : false;
            
            // پیدا کردن فرم مربوطه
            const form = isReceived ? isReceived.closest('form') : null;
            if (!form) return;
            
            // پیدا کردن فیلدهای باطری فرسوده در فرم مربوطه
            const usedBatteryAmpGroup = form.querySelector('[id$="-used-battery-amp-group"]');
            const usedBatteryTypeGroup = form.querySelector('[id$="-used-battery-type-group"]');
            const usedBatteryDescGroup = form.querySelector('[id$="-used-battery-desc-group"]');
            
            if (isReceivedValue) {
                if (usedBatteryAmpGroup) {
                    usedBatteryAmpGroup.style.display = 'block';
                    usedBatteryAmpGroup.classList.remove('hidden');
                }
                if (usedBatteryTypeGroup) {
                    usedBatteryTypeGroup.style.display = 'block';
                    usedBatteryTypeGroup.classList.remove('hidden');
                }
                if (usedBatteryDescGroup) {
                    usedBatteryDescGroup.style.display = 'block';
                    usedBatteryDescGroup.classList.remove('hidden');
                }
                
                // تنظیم required برای فیلدهای باطری فرسوده (همه فیلدها اختیاری هستند)
                const usedBatteryAmpInput = usedBatteryAmpGroup?.querySelector('input[name="used_battery_ampere"]');
                if (usedBatteryAmpInput) usedBatteryAmpInput.required = false;
            } else {
                if (usedBatteryAmpGroup) {
                    usedBatteryAmpGroup.style.display = 'none';
                    usedBatteryAmpGroup.classList.add('hidden');
                }
                if (usedBatteryTypeGroup) {
                    usedBatteryTypeGroup.style.display = 'none';
                    usedBatteryTypeGroup.classList.add('hidden');
                }
                if (usedBatteryDescGroup) {
                    usedBatteryDescGroup.style.display = 'none';
                    usedBatteryDescGroup.classList.add('hidden');
                }
                
                // حذف required از فیلدهای باطری فرسوده و پاک کردن مقادیر
                const usedBatteryAmpInput = usedBatteryAmpGroup?.querySelector('input[name="used_battery_ampere"]');
                const usedBatteryTypeInput = usedBatteryTypeGroup?.querySelector('input[name="used_battery_type"]');
                const usedBatteryDescInput = usedBatteryDescGroup?.querySelector('input[name="used_battery_desc"]');
                
                if (usedBatteryAmpInput) {
                    usedBatteryAmpInput.required = false;
                    usedBatteryAmpInput.value = '';
                }
                if (usedBatteryTypeInput) {
                    usedBatteryTypeInput.required = false;
                    usedBatteryTypeInput.value = '';
                }
                if (usedBatteryDescInput) {
                    usedBatteryDescInput.value = '';
                }
            }
        }

        // تابع مدیریت نمایش بخش‌های پرداخت
        function togglePaymentSection(sectionId, button) {
            const section = document.getElementById(sectionId);
            if (!section) return;

            // اگر بخش در حال نمایش است، مخفی کن
            if (section.style.display === 'block') {
                section.style.display = 'none';
                button.classList.remove('active');
            } else {
                // اگر بخش مخفی است، نمایش بده
                section.style.display = 'block';
                button.classList.add('active');
            }
        }

        // جستجوی معرف‌ها با Ajax
        class ReferrerSearch {
            constructor(input, resultsContainer, hiddenInput) {
                this.input = input;
                this.resultsContainer = resultsContainer;
                this.hiddenInput = hiddenInput;
                this.timeout = null;
                this.currentTerm = '';

                this.init();
            }

            init() {
                this.input.addEventListener('input', (e) => {
                    this.handleInput(e.target.value);
                });

                this.input.addEventListener('focus', () => {
                    if (this.input.value.length >= 2) {
                        this.search(this.input.value);
                    }
                });

                // بستن نتایج با کلیک خارج
                document.addEventListener('click', (e) => {
                    if (!this.input.contains(e.target) && !this.resultsContainer.contains(e.target)) {
                        this.hideResults();
                    }
                });
            }

            handleInput(value) {
                clearTimeout(this.timeout);
                this.timeout = setTimeout(() => {
                    if (value.length >= 2) {
                        this.search(value);
        } else {
                        this.hideResults();
                    }
                }, 300);
            }

            async search(term) {
                if (term === this.currentTerm) return;

                this.currentTerm = term;
                this.showLoading();

                try {
                    const response = await fetch(`ajax/search_referrers_simple.php?q=${encodeURIComponent(term)}`);
                    const data = await response.json();

                    this.hideLoading();

                    if (data.success && data.referrers.length > 0) {
                        this.showResults(data.referrers);
                    } else {
                        this.showNoResults();
                    }
                } catch (error) {
                    this.hideLoading();
                    this.showError('خطا در جستجو');
                }
            }

            showResults(referrers) {
                const html = referrers.map(referrer => `
                    <div class="referrer-item" data-id="${referrer.id}" data-name="${referrer.name}" data-phone="${referrer.phone}">
                        <div class="referrer-info">
                            <div class="referrer-name">${referrer.name}</div>
                            <div class="referrer-phone">${referrer.phone}</div>
                            ${referrer.national_id ? `<div class="referrer-national-id">کد ملی: ${referrer.national_id}</div>` : ''}
                        </div>
                        <button type="button" class="btn btn-sm btn-primary select-referrer">انتخاب</button>
                    </div>
                `).join('');

                this.resultsContainer.innerHTML = html;
                this.resultsContainer.classList.add('show');

                // اضافه کردن event listenerها بعد از اینکه HTML اضافه شد
                setTimeout(() => {
                    // اضافه کردن event listener برای دکمه‌های انتخاب
                    this.resultsContainer.querySelectorAll('.select-referrer').forEach(btn => {
                        btn.addEventListener('click', (e) => {
                            e.preventDefault();
                            e.stopPropagation();
                            const item = e.target.closest('.referrer-item');
                            this.selectReferrer(item.dataset.id, item.dataset.name, item.dataset.phone);
                        });
                    });

                    // اضافه کردن event listener برای کل آیتم (برای کلیک روی کل ردیف)
                    this.resultsContainer.querySelectorAll('.referrer-item').forEach(item => {
                        item.addEventListener('click', (e) => {
                            if (!e.target.classList.contains('select-referrer')) {
                                const selectBtn = item.querySelector('.select-referrer');
                                if (selectBtn) {
                                    selectBtn.click();
                                }
                            }
                        });
                    });
                }, 10);
            }

            selectReferrer(id, name, phone) {
                this.input.value = name;
                this.hiddenInput.value = id;
                this.hideResults();

                // نمایش toast
                Toastify({
                    text: `معرف "${name}" انتخاب شد`,
                    backgroundColor: '#28a745',
                    gravity: 'top',
                    position: 'right'
                }).showToast();
            }

            showLoading() {
                this.resultsContainer.innerHTML = '<div class="text-center py-2"><div class="spinner-border spinner-border-sm" role="status"></div></div>';
                this.resultsContainer.classList.add('show');
            }

            hideLoading() {
                this.resultsContainer.classList.remove('loading');
            }

            showNoResults() {
                this.resultsContainer.innerHTML = '<div class="text-center py-2 text-muted">نتیجه‌ای یافت نشد</div>';
                this.resultsContainer.classList.add('show');
            }

            showError(message) {
                this.resultsContainer.innerHTML = `<div class="text-center py-2 text-danger">${message}</div>`;
                this.resultsContainer.classList.add('show');
            }

            hideResults() {
                this.resultsContainer.classList.remove('show');
                setTimeout(() => {
                    if (!this.resultsContainer.classList.contains('show')) {
                        this.resultsContainer.innerHTML = '';
                    }
                }, 300);
            }
        }

        // مدیریت ثبت معرف جدید
    function openQuickReferrerModal(formType) {
        const modal = document.getElementById('quick-referrer-modal');
            modal.style.display = 'flex';

            // تنظیم form type برای callback
            modal.setAttribute('data-form-type', formType);

            // فوکوس روی فیلد نام
        setTimeout(() => {
                modal.querySelector('[name="referrer_name"]').focus();
        }, 100);
    }

    // ثبت معرف جدید
    function registerReferrer() {
        const form = document.getElementById('add-new-referrer-form');
        const formData = new FormData(form);
        
        // اعتبارسنجی
        const name = form.querySelector('[name="referrer_name"]').value.trim();
        if (!name) {
            alert('نام معرف الزامی است.');
            return;
        }

        // ارسال درخواست
        fetch('dashboard.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.text())
        .then(data => {
            // بررسی موفقیت از طریق بررسی وجود پیام موفقیت
            if (data.includes('معرف با موفقیت ثبت شد')) {
                // بستن مودال
                hideModal('add-new-referrer-modal');
                
                // پاک کردن فرم
                form.reset();
                
                // انتخاب معرف جدید در فیلد معرف
                const formType = document.getElementById('quick-referrer-modal').getAttribute('data-form-type');
                refreshAndSelectReferrer(formType);
                
                // نمایش پیام موفقیت
                Toastify({
                    text: 'معرف با موفقیت ثبت شد',
                    backgroundColor: '#28a745',
                    gravity: 'top',
                    position: 'right'
                }).showToast();
            } else {
                // نمایش خطا
                Toastify({
                    text: 'خطا در ثبت معرف',
                    backgroundColor: '#dc3545',
                    gravity: 'top',
                    position: 'right'
                }).showToast();
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Toastify({
                text: 'خطا در ارتباط با سرور',
                backgroundColor: '#dc3545',
                gravity: 'top',
                position: 'right'
            }).showToast();
        });
    }
    
        function hideQuickReferrerModal() {
            const modal = document.getElementById('quick-referrer-modal');
            modal.style.display = 'none';
        }

        // ارسال فرم معرف سریع
        function submitQuickReferrer() {
            const form = document.getElementById('quick-referrer-form');
            if (form) {
                // اعتبارسنجی فرم
                const nameInput = form.querySelector('[name="referrer_name"]');
                const phoneInput = form.querySelector('[name="referrer_phone"]');

                if (!nameInput.value.trim()) {
                    alert('نام معرف الزامی است.');
                    nameInput.focus();
                    return;
                }

                if (!phoneInput.value.trim()) {
                    alert('شماره تماس الزامی است.');
                    phoneInput.focus();
                    return;
                }

                // ارسال فرم
                const formData = new FormData(form);

                fetch('dashboard.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.text())
                .then(html => {
                    // اگر پاسخ موفقیت‌آمیز باشد
                    if (html.includes('معرف جدید با موفقیت ثبت شد')) {
                        // بستن مودال
                        hideQuickReferrerModal();

                        // نمایش toast موفقیت
                        Toastify({
                            text: 'معرف جدید با موفقیت ثبت شد',
                            backgroundColor: '#28a745',
                            gravity: 'top',
                            position: 'right'
                        }).showToast();

                        // انتخاب مستقیم معرف جدید
                        const formType = document.getElementById('quick-referrer-modal').getAttribute('data-form-type');
                        const form = document.getElementById(formType + '-customer-form');
                        
                        if (form) {
                            const referrerInput = form.querySelector('input[name="referrer_info"]');
                            const referrerHidden = form.querySelector('input[name="referrer_id"]');
                            const nameInput = document.querySelector('#quick-referrer-modal [name="referrer_name"]');
                            
                            if (referrerInput && referrerHidden && nameInput) {
                                referrerInput.value = nameInput.value;
                                // ID را از پاسخ استخراج کنیم یا از آخرین معرف استفاده کنیم
                                setTimeout(() => {
                                    refreshAndSelectReferrer(formType);
                                }, 500);
                            }
                        }

                    } else {
                        // نمایش خطا
                        Toastify({
                            text: 'خطا در ثبت معرف جدید',
                            backgroundColor: '#dc3545',
                            gravity: 'top',
                            position: 'right'
                        }).showToast();
                    }
                })
                .catch(error => {
                    Toastify({
                        text: 'خطا در ارتباط با سرور',
                        backgroundColor: '#dc3545',
                        gravity: 'top',
                        position: 'right'
                    }).showToast();
                });
            }
        }

        // ارسال فرم معرف جدید
        document.addEventListener('DOMContentLoaded', function() {
            const quickReferrerForm = document.getElementById('quick-referrer-form');

            if (quickReferrerForm) {
                quickReferrerForm.addEventListener('submit', async function(e) {
                    e.preventDefault();

                    const formData = new FormData(this);
                    const modal = document.getElementById('quick-referrer-modal');
                    const formType = modal.getAttribute('data-form-type');

                    try {
                        const response = await fetch('dashboard.php', {
                            method: 'POST',
                            body: formData
                        });

                        const html = await response.text();

                        // اگر پاسخ موفقیت‌آمیز باشد
                        if (html.includes('معرف جدید با موفقیت ثبت شد')) {
                            // بستن مودال
                            hideQuickReferrerModal();

                            // نمایش toast موفقیت
                    Toastify({ 
                                text: 'معرف جدید با موفقیت ثبت شد',
                                backgroundColor: '#28a745',
                        gravity: 'top',
                                position: 'right'
                    }).showToast();
                
                            // refresh لیست معرف‌ها در فاکتور و انتخاب خودکار
                            setTimeout(() => {
                                refreshAndSelectReferrer(formType);
                            }, 500);

                        } else {
                            // نمایش خطا
                    Toastify({ 
                                text: 'خطا در ثبت معرف جدید',
                                backgroundColor: '#dc3545',
                        gravity: 'top',
                                position: 'right'
                    }).showToast();
                }
                
                    } catch (error) {
            Toastify({ 
                            text: 'خطا در ارتباط با سرور',
                            backgroundColor: '#dc3545',
                gravity: 'top',
                            position: 'right'
            }).showToast();
                    }
                });
            }
        });

        // refresh جستجوی معرف‌ها بعد از ثبت جدید
        function refreshReferrerSearch(formType) {
            const referrerInput = document.querySelector(`#${formType}-customer-form [name="referrer_info"]`);
            const referrerHidden = document.querySelector(`#${formType}-customer-form [name="referrer_id"]`);

            if (referrerInput && referrerHidden) {
                // پاک کردن فیلدهای فعلی
                referrerInput.value = '';
                referrerHidden.value = '';

                // جستجوی مجدد برای نمایش لیست به‌روز شده
                if (referrerInput.referrerSearch) {
                    referrerInput.referrerSearch.search('');
                }
            }
        }

        // refresh و انتخاب خودکار معرف جدید
        async function refreshAndSelectReferrer(formType) {
            // پیدا کردن فیلدهای معرف در فرم مشخص
            const form = document.getElementById(formType + '-customer-form');
            if (!form) {
                console.error('فرم پیدا نشد:', formType + '-customer-form');
                return;
            }
            
            const referrerInput = form.querySelector('input[name="referrer_info"]');
            const referrerHidden = form.querySelector('input[name="referrer_id"]');

            if (!referrerInput || !referrerHidden) {
                console.error('فیلدهای معرف پیدا نشدند');
                return;
            }

            try {
                // جستجوی معرف‌های اخیر
                const response = await fetch('ajax/search_referrers_simple.php?q=');
                const data = await response.json();

                if (data.success && data.referrers.length > 0) {
                    // انتخاب آخرین معرف (معرف جدید)
                    const latestReferrer = data.referrers[0];

                    referrerInput.value = latestReferrer.name;
                    referrerHidden.value = latestReferrer.id;

                    // نمایش toast
                    Toastify({
                        text: `معرف "${latestReferrer.name}" در فاکتور انتخاب شد`,
                        backgroundColor: '#28a745',
                        gravity: 'top',
                        position: 'right'
                    }).showToast();

                    console.log('معرف انتخاب شد:', latestReferrer);
                } else {
                    console.log('هیچ معرفی پیدا نشد');
                }
            } catch (error) {
                console.error('خطا در انتخاب معرف جدید:', error);
            }
        }


        // تابع نمایش مودال
        function showModal(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.classList.add('show');
                modal.style.display = 'flex';

                // اضافه کردن backdrop
                const backdrop = document.createElement('div');
                backdrop.className = 'modal-backdrop';
                backdrop.style.cssText = `
                    position: fixed;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100%;
                    background-color: rgba(0, 0, 0, 0.5);
                    z-index: 1040;
                `;
                document.body.appendChild(backdrop);
                
                // اولیه‌سازی مجدد PhoneSearch برای modal های مشتری
                if (modalId.includes('customer-modal')) {
                    setTimeout(() => {
                        initPhoneSearch();
                    }, 100);
                }
            } else {
                console.error('Modal not found:', modalId);
            }
        }

        // تابع بستن مودال
        function hideModal(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.style.display = 'none';
                modal.classList.remove('show');

                // حذف backdrop
                const backdrop = document.querySelector('.modal-backdrop');
                if (backdrop) {
                    backdrop.remove();
                }
            }
        }

        // کلاس جستجوی مشتری بر اساس شماره تلفن
        class PhoneSearch {
            constructor(input, suggestionsContainer, form) {
                this.input = input;
                this.suggestionsContainer = suggestionsContainer;
                this.form = form;
                this.debounceTimer = null;
                this.init();
            }

            init() {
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

                // جلوگیری از نمایش autocomplete گوگل
                this.input.addEventListener('keydown', (e) => {
                    if (e.key === 'Tab' || e.key === 'Enter') {
                        e.preventDefault();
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

                // اضافه کردن event listeners
                this.suggestionsContainer.querySelectorAll('.phone-suggestion-item').forEach(item => {
                    item.addEventListener('click', (e) => {
                        e.preventDefault();
                        const customer = JSON.parse(item.dataset.customer);
                        this.selectCustomer(customer);
                    });
                });
            }

            selectCustomer(customer) {
                // پر کردن فیلدهای فرم
                this.form.querySelector('[name="name"]').value = customer.name || '';
                this.form.querySelector('[name="national_id"]').value = customer.national_id || '';
                this.form.querySelector('[name="birth_date"]').value = customer.birth_date ? this.formatDate(customer.birth_date) : '';
                this.form.querySelector('[name="address"]').value = customer.address || '';
                
                // پر کردن تاریخ خرید
                // if (customer.purchase_date) {
                //     this.form.querySelector('[name="purchase_date"]').value = this.formatDate(customer.purchase_date);
                // }

                // مخفی کردن پیشنهادات
                this.hideSuggestions();

                // نمایش اطلاعات کامل مشتری
                this.showCustomerInfo(customer);
            }
            
            showCustomerInfo(customer) {
                // محاسبه وضعیت بدهی
                const totalAmount = parseFloat(customer.total_amount) || 0;
                const totalPaid = (parseFloat(customer.payment_cash) || 0) + 
                                 (parseFloat(customer.payment_card) || 0) + 
                                 (parseFloat(customer.payment_check) || 0);
                const debtStatus = totalAmount - totalPaid;
                
                // نمایش وضعیت مشتری در بخش payment-summary
                this.updateCustomerStatusInSummary(debtStatus);
                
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

                // نمایش پیام موفقیت با اطلاعات کامل
                Toastify({
                    text: infoMessage,
                    backgroundColor: '#28a745',
                    gravity: 'top',
                    position: 'right',
                    duration: 5000,
                    close: true
                }).showToast();
            }

            updateCustomerStatusInSummary(debtStatus) {
                // پیدا کردن فرم فعلی
                const form = this.form;
                const formType = form.querySelector('input[name="phone"]')?.getAttribute('data-form-type') || 'add';
                
                // پیدا کردن عنصر وضعیت مشتری
                const statusElement = document.getElementById(`${formType}-customer-status`);
                const financialStatusDiv = document.getElementById(`${formType}-financial-status`);
                const statusTypeElement = document.getElementById(`${formType}-financial-status-type`);
                const statusAmountElement = document.getElementById(`${formType}-financial-status-amount`);
                const settlementBtn = document.getElementById(`${formType}-settlement-btn`);
                
                if (!statusElement || !financialStatusDiv) return;
                
                // ذخیره وضعیت برای استفاده در تابع تسویه
                window[`${formType}_debt_status`] = debtStatus;
                
                if (debtStatus > 0) {
                    // بدهکار
                    statusElement.innerHTML = `<span class="text-danger">بدهکار: ${new Intl.NumberFormat('fa-IR').format(debtStatus)} ریال</span>`;
                    
                    // نمایش بخش وضعیت مالی
                    if (statusTypeElement) statusTypeElement.textContent = 'بدهکار';
                    if (statusTypeElement) statusTypeElement.className = 'fw-bold text-danger';
                    if (statusAmountElement) statusAmountElement.textContent = new Intl.NumberFormat('fa-IR').format(debtStatus) + ' ریال';
                    if (settlementBtn) settlementBtn.innerHTML = '<i class="fa-solid fa-plus"></i> تسویه (اضافه کردن به مبلغ کل)';
                    if (settlementBtn) settlementBtn.className = 'btn btn-danger btn-sm';
                    financialStatusDiv.style.display = 'block';
                    
                } else if (debtStatus < 0) {
                    // بستانکار
                    const creditorAmount = Math.abs(debtStatus);
                    statusElement.innerHTML = `<span class="text-success">بستانکار: ${new Intl.NumberFormat('fa-IR').format(creditorAmount)} ریال</span>`;
                    
                    // نمایش بخش وضعیت مالی
                    if (statusTypeElement) statusTypeElement.textContent = 'بستانکار';
                    if (statusTypeElement) statusTypeElement.className = 'fw-bold text-success';
                    if (statusAmountElement) statusAmountElement.textContent = new Intl.NumberFormat('fa-IR').format(creditorAmount) + ' ریال';
                    if (settlementBtn) settlementBtn.innerHTML = '<i class="fa-solid fa-minus"></i> تسویه (کم کردن از مبلغ کل)';
                    if (settlementBtn) settlementBtn.className = 'btn btn-success btn-sm';
                    financialStatusDiv.style.display = 'block';
                    
                } else {
                    // تسویه شده
                    statusElement.innerHTML = `<span class="text-muted">تسویه شده</span>`;
                    financialStatusDiv.style.display = 'none';
                }
            }

            // تابع تسویه وضعیت مالی مشتری
            settleFinancialStatus(formType) {
                const debtStatus = window[`${formType}_debt_status`];
                if (debtStatus === undefined || debtStatus === 0) {
                    this.showToast('وضعیت مالی مشتری تسویه شده است', 'info');
                    return;
                }
                
                // پیدا کردن فیلد مبلغ کل
                const totalAmountField = document.querySelector(`#${formType}-customer-form input[name="total_amount"]`);
                if (!totalAmountField) {
                    this.showToast('فیلد مبلغ کل پیدا نشد', 'error');
                    return;
                }
                
                // دریافت مبلغ فعلی کل
                const currentTotalAmount = parseInt(totalAmountField.value.replace(/,/g, '')) || 0;
                let newTotalAmount;
                
                if (debtStatus > 0) {
                    // بدهکار - اضافه کردن به مبلغ کل
                    newTotalAmount = currentTotalAmount + debtStatus;
                    this.showToast(`مبلغ ${new Intl.NumberFormat('fa-IR').format(debtStatus)} ریال به مبلغ کل اضافه شد`, 'success');
                } else {
                    // بستانکار - کم کردن از مبلغ کل
                    const creditorAmount = Math.abs(debtStatus);
                    newTotalAmount = Math.max(0, currentTotalAmount - creditorAmount);
                    this.showToast(`مبلغ ${new Intl.NumberFormat('fa-IR').format(creditorAmount)} ریال از مبلغ کل کم شد`, 'success');
                }
                
                // به‌روزرسانی مبلغ کل
                totalAmountField.value = new Intl.NumberFormat('fa-IR').format(newTotalAmount);
                
                // اجرای محاسبات مجدد
                this.calculateSummary();
                
                // مخفی کردن بخش وضعیت مالی
                const financialStatusDiv = document.getElementById(`${formType}-financial-status`);
                if (financialStatusDiv) {
                    financialStatusDiv.style.display = 'none';
                }
                
                // به‌روزرسانی وضعیت مشتری
                this.updateCustomerStatusInSummary(0);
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
                try {
                    const date = new Date(dateStr);
                    if (isNaN(date.getTime())) {
                        return dateStr; // اگر تاریخ معتبر نیست، همان را برگردان
                    }
                    
                    // استفاده از کتابخانه JalaliDate برای تبدیل
                    const jalaliDate = JalaliDate.toJalali(date);
                    return `${jalaliDate[2]}/${jalaliDate[1]}/${jalaliDate[0]}`;
                } catch (e) {
                    console.error('خطا در تبدیل تاریخ:', e);
                    return dateStr;
                }
            }

            hideSuggestions() {
                this.suggestionsContainer.classList.remove('show');
                setTimeout(() => {
                    if (!this.suggestionsContainer.classList.contains('show')) {
                        this.suggestionsContainer.innerHTML = '';
                    }
                }, 300);
            }
        }

        // اضافه کردن جستجوی معرف به فرم‌های فاکتور
    document.addEventListener('DOMContentLoaded', function() {
            // برای فرم اضافه کردن
            const addReferrerInput = document.querySelector('input[name="referrer_info"]');
            const addReferrerResults = document.querySelector('.referrer-results');
            const addReferrerHidden = document.querySelector('input[name="referrer_id"]');

            if (addReferrerInput && addReferrerResults && addReferrerHidden) {
                addReferrerInput.referrerSearch = new ReferrerSearch(addReferrerInput, addReferrerResults, addReferrerHidden);
            }

            // برای فرم ویرایش
            const editReferrerInput = document.querySelector('#edit-customer-form input[name="referrer_info"]');
            const editReferrerResults = document.querySelector('#edit-customer-form .referrer-results');
            const editReferrerHidden = document.querySelector('#edit-customer-form input[name="referrer_id"]');

            if (editReferrerInput && editReferrerResults && editReferrerHidden) {
                editReferrerInput.referrerSearch = new ReferrerSearch(editReferrerInput, editReferrerResults, editReferrerHidden);
            }
            
            // اضافه کردن event listener برای radio button های باطری فرسوده
            const usedBatteryRadios = document.querySelectorAll('input[name="used_battery_received"]');
            usedBatteryRadios.forEach(radio => {
                radio.addEventListener('change', toggleUsedBatteryFields);
            });
            
            // مخفی کردن فیلدهای باطری فرسوده در ابتدا (فقط برای فرم اضافه کردن)
            const addUsedBatteryAmpGroup = document.querySelector('#add-used-battery-amp-group');
            const addUsedBatteryTypeGroup = document.querySelector('#add-used-battery-type-group');
            const addUsedBatteryDescGroup = document.querySelector('#add-used-battery-desc-group');
            
            if (addUsedBatteryAmpGroup) addUsedBatteryAmpGroup.style.display = 'none';
            if (addUsedBatteryTypeGroup) addUsedBatteryTypeGroup.style.display = 'none';
            if (addUsedBatteryDescGroup) addUsedBatteryDescGroup.style.display = 'none';

            // اضافه کردن جستجوی مشتری بر اساس شماره تلفن
            // فقط برای فیلدهای شماره تلفن مشخص
            window.initPhoneSearch = function() {
                const phoneInputs = document.querySelectorAll('input[name="phone"][data-form-type]');
                
                phoneInputs.forEach(input => {
                    const formType = input.getAttribute('data-form-type');
                    const suggestionsContainer = document.querySelector(`#${formType}-phone-suggestions`);
                    const form = document.querySelector(`#${formType}-customer-form`);
                    
                    if (suggestionsContainer && form && !input.phoneSearch) {
                        input.phoneSearch = new PhoneSearch(input, suggestionsContainer, form);
                    }
                });
            };
            
            // اجرای اولیه
            initPhoneSearch();
            
            // اجرای مجدد هنگام نمایش modal
            document.addEventListener('click', function(e) {
                if (e.target.matches('[onclick*="showModal"]') || e.target.closest('[onclick*="showModal"]')) {
                    setTimeout(initPhoneSearch, 100);
                }
            });
        });
    </script>

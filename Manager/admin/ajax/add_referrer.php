<?php
/**
 * اضافه کردن معرف جدید
 */

// جلوگیری از نمایش خطاها در JSON response
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';

// بررسی وجود کلاس SMSHelper قبل از require
if (file_exists(dirname(dirname(dirname(dirname(__FILE__)))) . '/includes/SMSHelper.php')) {
    require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/includes/SMSHelper.php';
}

header('Content-Type: application/json; charset=utf-8');

// CSRF protection removed for this endpoint
// Only basic authentication check remains

// بررسی احراز هویت ساده
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// بررسی اینکه کاربر وارد شده باشد
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'لطفاً ابتدا وارد شوید'
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

// بررسی دسترسی ادمین یا منیجر
if (!in_array($_SESSION['role'], ['admin', 'manager'])) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'دسترسی غیرمجاز'
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $manager_id = (int)($_POST['manager_id'] ?? 0);
    $referral_code = trim($_POST['referral_code'] ?? '');
    
    // اعتبارسنجی ورودی‌ها
    if (empty($name)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'نام معرف الزامی است'
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }
    
    if (empty($phone)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'شماره تماس الزامی است'
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }
    
    if ($manager_id <= 0) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'اپراتور مسئول الزامی است'
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }
    
    // بررسی وجود اپراتور (ادمین یا منیجر)
    $db = Database::getInstance();
    $db->query("SELECT id FROM users WHERE id = :manager_id AND role IN ('admin', 'manager')", ['manager_id' => $manager_id]);
    $manager = $db->getOne();
    
    if (!$manager) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'اپراتور انتخاب شده یافت نشد'
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }
    
    // بررسی اینکه شماره تلفن متعلق به یک منیجر نباشد
    $db->query("SELECT id, name FROM users WHERE phone = :phone AND role = 'manager'", ['phone' => $phone]);
    $existingManager = $db->getOne();
    
    if ($existingManager) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'این شماره تلفن متعلق به یک منیجر است و نمی‌تواند به عنوان معرف ثبت شود.'
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }
    
    // بررسی وجود معرف با همین شماره
    $db->query("SELECT id FROM referrers WHERE phone = :phone", ['phone' => $phone]);
    $existingReferrer = $db->getOne();
    
    if ($existingReferrer) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'این شماره تلفن قبلاً به عنوان معرف ثبت شده است.'
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }
    
    // اگر کد معرف خالی باشد، از شماره تلفن استفاده کن
    if (empty($referral_code)) {
        $referral_code = $phone;
    }
    
    // بررسی تکراری بودن کد معرف
    $db->query("SELECT id FROM referrers WHERE referral_code = :code", ['code' => $referral_code]);
    $existingCode = $db->getOne();
    
    if ($existingCode) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'این کد معرف قبلاً استفاده شده است. لطفاً کد دیگری انتخاب کنید.'
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }
    
    // اضافه کردن معرف جدید
    $db->query("
        INSERT INTO referrers (name, phone, referral_code, manager_id, created_at) 
        VALUES (:name, :phone, :referral_code, :manager_id, NOW())
    ", [
        'name' => $name,
        'phone' => $phone,
        'referral_code' => $referral_code,
        'manager_id' => $manager_id
    ]);
    
    $referrerId = $db->lastInsertId();
    
    // ارسال پیامک خوش‌آمدگویی به معرف
    try {
        // بررسی وجود کلاس SMSHelper
        if (class_exists('SMSHelper') && class_exists('Utils')) {
            $smsHelper = new SMSHelper();
            $smsResult = $smsHelper->sendReferrerWelcome($name, $referral_code, $phone);
            
            // لاگ نتیجه ارسال پیامک
            if (isset($smsResult['error'])) {
                if (method_exists('Utils', 'logSystem')) {
                    Utils::logSystem("خطا در ارسال پیامک خوش‌آمدگویی معرف {$name} ({$phone}): " . $smsResult['error'], 'sms_warning');
                }
            } else {
                if (method_exists('Utils', 'logSystem')) {
                    Utils::logSystem("پیامک خوش‌آمدگویی با موفقیت برای معرف {$name} ({$phone}) ارسال شد", 'sms_success');
                }
            }
        }
    } catch (Exception $e) {
        // خطا را نادیده بگیر تا JSON response خراب نشود
        if (class_exists('Utils') && method_exists('Utils', 'logSystem')) {
            Utils::logSystem("خطا در ارسال پیامک خوش‌آمدگویی معرف: " . $e->getMessage(), 'sms_error');
        }
    } catch (Error $e) {
        // خطا را نادیده بگیر تا JSON response خراب نشود
    }
    
    // لاگ سیستم (با بررسی وجود کلاس)
    if (class_exists('Utils') && method_exists('Utils', 'logSystem')) {
        Utils::logSystem("Referrer added: {$name} ({$phone}) assigned to manager ID {$manager_id}", 'info');
    }
    
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'معرف با موفقیت اضافه شد',
        'referrer_id' => $referrerId
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    if (class_exists('Utils') && method_exists('Utils', 'logSystem')) {
        Utils::logSystem("Error adding referrer: " . $e->getMessage(), 'error');
    }
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'خطا در اضافه کردن معرف'
    ], JSON_UNESCAPED_UNICODE);
}
?>

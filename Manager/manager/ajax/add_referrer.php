<?php
/**
 * AJAX endpoint برای اضافه کردن معرف جدید
 */

// جلوگیری از نمایش خطاها
error_reporting(E_ALL);
ini_set('display_errors', 0);

// شروع session قبل از require config
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// تنظیم هدر JSON قبل از require
header('Content-Type: application/json; charset=utf-8');

// require config
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';

// بررسی دسترسی منیجر
if (!isLoggedIn() || ($_SESSION['role'] !== 'manager' && $_SESSION['role'] !== 'operator')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز'], JSON_UNESCAPED_UNICODE);
    exit;
}

// بررسی درخواست POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'روش درخواست نامعتبر'], JSON_UNESCAPED_UNICODE);
    exit;
}

// بررسی CSRF token
if (!isset($_POST['csrf_token'])) {
    echo json_encode([
        'success' => false,
        'message' => 'CSRF token موجود نیست'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Utils::validateCSRFToken($_POST['csrf_token'])) {
    echo json_encode([
        'success' => false,
        'message' => 'CSRF token نامعتبر - لطفاً صفحه را رفرش کنید'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = Database::getInstance();
    $managerId = intval($_SESSION['user_id'] ?? 0);
    if ($managerId <= 0) {
        throw new Exception('شناسه منیجر نامعتبر است. لطفاً دوباره وارد شوید.');
    }
    
    // دریافت و اعتبارسنجی داده‌ها
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $referralCode = trim($_POST['referral_code'] ?? '');
    
    // اعتبارسنجی
    if (empty($name)) {
        throw new Exception('نام معرف الزامی است');
    }
    
    if (empty($phone)) {
        throw new Exception('شماره تلفن الزامی است');
    }
    
    // بررسی اینکه شماره تلفن متعلق به یک منیجر نباشد
    try {
        $db->query("SELECT id, name FROM users WHERE phone = :phone AND role = 'manager'", ['phone' => $phone]);
        if ($db->rowCount() > 0) {
            $manager = $db->getOne();
            throw new Exception('این شماره تلفن متعلق به یک منیجر است و نمی‌تواند به عنوان معرف ثبت شود.');
        }
    } catch (Exception $e) {
        // اگر خطای قبلی خودمان بود، آن را دوباره پرتاب کن
        if (strpos($e->getMessage(), 'منیجر') !== false) {
            throw $e;
        }
        throw new Exception('خطا در بررسی شماره تلفن: ' . $e->getMessage());
    }
    
    // بررسی تکراری بودن شماره تلفن در جدول معرف‌ها
    try {
        $db->query("SELECT id FROM referrers WHERE phone = :phone", ['phone' => $phone]);
        if ($db->rowCount() > 0) {
            throw new Exception('این شماره تلفن قبلاً به عنوان معرف ثبت شده است.');
        }
    } catch (Exception $e) {
        // اگر خطای قبلی خودمان بود، آن را دوباره پرتاب کن
        if (strpos($e->getMessage(), 'قبلاً') !== false) {
            throw $e;
        }
        throw new Exception('خطا در بررسی شماره تلفن: ' . $e->getMessage());
    }
    
    // تولید کد معرف اگر ارائه نشده باشد
    if (empty($referralCode)) {
        $referralCode = $phone; // استفاده از شماره تلفن به عنوان کد معرف
    }
    
    // بررسی تکراری بودن کد معرف
    try {
        $db->query("SELECT id FROM referrers WHERE referral_code = :code", ['code' => $referralCode]);
        if ($db->rowCount() > 0) {
            throw new Exception('کد معرف قبلاً استفاده شده است');
        }
    } catch (Exception $e) {
        throw new Exception('خطا در بررسی کد معرف: ' . $e->getMessage());
    }
    
    // اطمینان از وجود منیجر در جدول users (برای جلوگیری از خطای FK)
    $db->query("SELECT id FROM users WHERE id = :id", ['id' => $managerId]);
    if ($db->rowCount() === 0) {
        throw new Exception('شناسه منیجر نامعتبر است. لطفاً دوباره وارد شوید.');
    }

    // اضافه کردن معرف جدید
    try {
        $db->query("
            INSERT INTO referrers (name, phone, referral_code, manager_id, created_at) 
            VALUES (:name, :phone, :code, :manager_id, NOW())
        ", [
            'name' => $name,
            'phone' => $phone,
            'code' => $referralCode,
            'manager_id' => $managerId
        ]);
    } catch (Exception $e) {
        throw new Exception('خطا در ثبت معرف: ' . $e->getMessage());
    }
    
    // ارسال پیامک خوش‌آمدگویی به معرف
    try {
        $smsPath = dirname(dirname(dirname(dirname(__FILE__)))) . '/includes/SMSHelper.php';
        if (file_exists($smsPath)) {
            require_once $smsPath;
            if (class_exists('SMSHelper')) {
                $smsHelper = new SMSHelper();
                
                if ($smsHelper->isEnabled()) {
                    $smsResult = $smsHelper->sendReferrerWelcome($name, $referralCode, $phone);
                    
                    if (isset($smsResult['error'])) {
                        Utils::logSystem("خطا در ارسال پیامک خوش‌آمدگویی معرف {$name} ({$phone}): " . $smsResult['error'], 'sms_warning');
                    } else {
                        Utils::logSystem("پیامک خوش‌آمدگویی با موفقیت برای معرف {$name} ({$phone}) ارسال شد", 'sms_success');
                    }
                } else {
                    Utils::logSystem("سرویس SMS غیرفعال است - پیامک برای معرف {$name} ارسال نشد", 'sms_info');
                }
            }
        }
    } catch (Exception $e) {
        Utils::logSystem("خطا در ارسال پیامک خوش‌آمدگویی معرف: " . $e->getMessage(), 'sms_error');
    }
    
    // ثبت لاگ
    Utils::logSystem("معرف جدید اضافه شد: {$name} ({$phone}) توسط منیجر ID: {$managerId}", 'referrer_added');
    
    echo json_encode([
        'success' => true, 
        'message' => 'معرف با موفقیت اضافه شد و پیام خوش‌آمدگویی ارسال شد',
        'data' => [
            'name' => $name,
            'phone' => $phone,
            'referral_code' => $referralCode
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
    
} catch (Exception $e) {
    Utils::logSystem("خطا در اضافه کردن معرف: " . $e->getMessage(), 'error');
    
    // اطمینان از اینکه خروجی JSON معتبر است
    header('Content-Type: application/json; charset=utf-8');
    
    echo json_encode([
        'success' => false, 
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// در صورت عدم رخ دادن هیچ یک از موارد بالا، پاسخ پیش‌فرض
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => false, 
    'message' => 'خطای نامشخص در پردازش درخواست'
], JSON_UNESCAPED_UNICODE);
exit;
?>

<?php
/**
 * دریافت کد معرف بعدی برای منیجر
 * سیستم خودکار تولید کد معرف
 */
require_once dirname(dirname(dirname(__DIR__))) . '/config.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// بررسی دسترسی منیجر
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'manager') {
    echo json_encode([
        'success' => false,
        'message' => 'دسترسی غیرمجاز'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $db = Database::getInstance();
    $managerId = $_SESSION['user_id'];
    
    // تابع تبدیل اعداد فارسی/عربی به انگلیسی
    function convertPersianToEnglish($string) {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        
        $string = str_replace($persian, $english, $string);
        $string = str_replace($arabic, $english, $string);
        
        return $string;
    }
    
    // دریافت کد معرف منیجر
    $db->query("SELECT referral_code FROM users WHERE id = :id", ['id' => $managerId]);
    $manager = $db->getOne();
    
    if (!$manager || empty($manager['referral_code'])) {
        echo json_encode([
            'success' => false,
            'message' => 'کد معرف منیجر تنظیم نشده است'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    $managerCode = $manager['referral_code'];
    
    // استخراج عدد پایه از کد منیجر (مثلاً 1000، 2000)
    // تبدیل اعداد فارسی به انگلیسی قبل از intval
    $managerCodeEnglish = convertPersianToEnglish($managerCode);
    $baseCode = intval($managerCodeEnglish);
    
    // اگر کد منیجر عدد نیست یا صفر است، از 8000 استفاده کن
    if ($baseCode <= 0) {
        $baseCode = 8000;
    }
    
    // پیدا کردن آخرین کد معرف این منیجر که با کد منیجر شروع شده
    // مثلاً اگر کد منیجر 1000 است، معرف‌ها باید 1001، 1002، ... باشند
    $db->query("
        SELECT referral_code 
        FROM referrers 
        WHERE manager_id = :managerId 
        AND referral_code REGEXP '^[0-9]+$'
        ORDER BY CAST(referral_code AS UNSIGNED) DESC 
        LIMIT 1
    ", ['managerId' => $managerId]);
    
    $lastReferrer = $db->getOne();
    
    if ($lastReferrer && !empty($lastReferrer['referral_code'])) {
        $lastCodeEnglish = convertPersianToEnglish($lastReferrer['referral_code']);
        $lastCode = intval($lastCodeEnglish);
        
        // بررسی کنیم که آخرین کد در محدوده کد منیجر هست یا نه
        // مثلاً اگر منیجر 1000 باشه، معرف‌ها باید 1001 تا 1999 باشن
        if ($lastCode >= $baseCode && $lastCode < ($baseCode + 1000)) {
            $nextCode = $lastCode + 1;
        } else {
            // اولین معرف برای این منیجر
            $nextCode = $baseCode + 1;
        }
        
        // اگر از محدوده خارج شد (مثلاً از 1999 گذشت)، از اول شروع کن
        if ($nextCode >= ($baseCode + 1000)) {
            $nextCode = $baseCode + 1;
        }
    } else {
        // اولین معرف این منیجر است
        // کد منیجر + 1
        $nextCode = $baseCode + 1;
    }
    
    // فرمت کد
    $suggestedCode = (string)$nextCode;
    
    // بررسی اینکه کد تکراری نباشه (در کل سیستم)
    $maxAttempts = 1000;
    $attempt = 0;
    
    while ($attempt < $maxAttempts) {
        $db->query("SELECT id FROM referrers WHERE referral_code = :code LIMIT 1", [
            'code' => $suggestedCode
        ]);
        
        if ($db->rowCount() == 0) {
            // کد آزاد است
            break;
        }
        
        // کد تکراری است، یکی اضافه کن
        $nextCode++;
        
        // اگر از محدوده منیجر خارج شد، از اول شروع کن
        if ($nextCode >= ($baseCode + 1000)) {
            $nextCode = $baseCode + 1;
        }
        
        $suggestedCode = (string)$nextCode;
        $attempt++;
    }
    
    echo json_encode([
        'success' => true,
        'suggested_code' => $suggestedCode,
        'manager_code' => $managerCode
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'خطا: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>


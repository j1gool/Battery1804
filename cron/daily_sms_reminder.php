<?php
/**
 * کران جان برای ارسال پیامک‌های دوره‌ای و تولد
 * اجرا: هر روز ساعت 10 صبح
 * 
 * این فایل باید از طریق Windows Task Scheduler اجرا شود:
 * schtasks /create /tn "Daily SMS Reminder" /tr "C:\xampp\php\php.exe C:\xampp\htdocs\battery-1804.ir\cron\daily_sms_reminder.php" /sc daily /st 10:00 /ru SYSTEM
 */

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/SMSHelper.php';
require_once dirname(__DIR__) . '/includes/jalali_date.php';

// تنظیم timezone به تهران
date_default_timezone_set('Asia/Tehran');

function logMessage($message) {
    $logFile = dirname(__DIR__) . '/logs/cron_sms.log';
    $logLine = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);
}

logMessage('=== شروع پردازش پیامک‌های دوره‌ای ===');

try {
    $db = Database::getInstance();
    $smsHelper = new SMSHelper();
    
    if (!$smsHelper->isEnabled()) {
        logMessage('❌ سرویس SMS غیرفعال است');
        exit;
    }
    
    $currentDate = date('Y-m-d');
    $currentMonth = date('n'); // ماه میلادی (1-12)
    $currentDay = date('j');   // روز میلادی (1-31)
    
    // 1. پیامک تولد - بررسی مشتریانی که امروز تولدشان است
    logMessage('📅 بررسی پیامک‌های تبریک تولد...');
    
    // تبدیل تاریخ امروز به شمسی
    $jalaliToday = JalaliDate::toJalali(date('Y-m-d'), 'Y/m/d');
    $jalaliParts = explode('/', $jalaliToday);
    $jalaliMonth = (int)$jalaliParts[1]; // ماه شمسی
    $jalaliDay = (int)$jalaliParts[2];   // روز شمسی
    
    $db->query("
        SELECT id, name, phone, birth_date 
        FROM customers 
        WHERE birth_date IS NOT NULL 
        AND birth_date != ''
    ");
    $customers = $db->getAll();
    
    $birthdayCount = 0;
    foreach ($customers as $customer) {
        if (empty($customer['birth_date'])) continue;
        
        // بررسی فرمت تاریخ تولد و تبدیل به شمسی
        $birthMonth = null;
        $birthDay = null;
        
        // اگر فرمت میلادی است (YYYY-MM-DD)
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $customer['birth_date'])) {
            $birthParts = explode('-', $customer['birth_date']);
            $gYear = (int)$birthParts[0];
            $gMonth = (int)$birthParts[1];
            $gDay = (int)$birthParts[2];
            
            // تبدیل میلادی به شمسی
            $jalaliBirth = JalaliDate::toJalali($customer['birth_date'], 'Y/m/d');
            $jalaliBirthParts = explode('/', $jalaliBirth);
            $birthMonth = (int)$jalaliBirthParts[1];
            $birthDay = (int)$jalaliBirthParts[2];
        }
        // اگر فرمت شمسی است (YYYY/MM/DD)
        elseif (preg_match('/^\d{4}\/\d{2}\/\d{2}$/', $customer['birth_date'])) {
            $birthParts = explode('/', $customer['birth_date']);
            $birthMonth = (int)$birthParts[1];
            $birthDay = (int)$birthParts[2];
        }
        
        // مقایسه ماه و روز تولد با تاریخ امروز
        if ($birthMonth && $birthDay && $birthMonth == $jalaliMonth && $birthDay == $jalaliDay) {
            logMessage("🎂 ارسال پیامک تولد برای: {$customer['name']} ({$customer['phone']})");
            $result = $smsHelper->sendBirthdayWishes($customer['name'], $customer['phone']);
            
            if (isset($result['error'])) {
                logMessage("❌ خطا در ارسال پیامک تولد: " . $result['error']);
            } else {
                logMessage("✅ پیامک تولد ارسال شد");
                $birthdayCount++;
            }
        }
    }
    
    logMessage("📊 تعداد پیامک‌های تولد ارسال شده: {$birthdayCount}");
    
    // 2. پیامک 3 ماه بعد از خرید
    logMessage('📧 بررسی پیامک 3 ماه بعد از خرید...');
    
    $db->query("
        SELECT id, name, phone, purchase_date
        FROM customers 
        WHERE purchase_date IS NOT NULL 
        AND purchase_date != ''
    ");
    $customers = $db->getAll();
    
    $threeMonthCount = 0;
    foreach ($customers as $customer) {
        if (empty($customer['purchase_date'])) continue;
        
        try {
            // تبدیل تاریخ شمسی به میلادی
            $purchaseParts = explode('/', $customer['purchase_date']);
            if (count($purchaseParts) === 3) {
                $purchaseYear = (int)$purchaseParts[0];
                $purchaseMonth = (int)$purchaseParts[1];
                $purchaseDay = (int)$purchaseParts[2];
                
                $gregorianPurchase = jalaliToGregorian($purchaseYear, $purchaseMonth, $purchaseDay);
                $purchaseTimestamp = mktime(0, 0, 0, $gregorianPurchase['month'], $gregorianPurchase['day'], $gregorianPurchase['year']);
                
                // محاسبه 3 ماه بعد
                $reminderDate = strtotime('+3 months', $purchaseTimestamp);
                $reminderDateStr = date('Y-m-d', $reminderDate);
                
                // اگر امروز 3 ماه بعد است
                if ($reminderDateStr == $currentDate) {
                    logMessage("📬 ارسال پیامک 3 ماه برای: {$customer['name']} ({$customer['phone']})");
                    $result = $smsHelper->sendFollowUp($customer['name'], $customer['phone'], '3month');
                    
                    if (isset($result['error'])) {
                        logMessage("❌ خطا در ارسال پیامک 3 ماه: " . $result['error']);
                    } else {
                        logMessage("✅ پیامک 3 ماه ارسال شد");
                        $threeMonthCount++;
                    }
                }
            }
        } catch (Exception $e) {
            logMessage("⚠️ خطا در پردازش تاریخ: " . $e->getMessage());
        }
    }
    
    logMessage("📊 تعداد پیامک‌های 3 ماه ارسال شده: {$threeMonthCount}");
    
    // 3. پیامک 6، 12 و 18 ماه بعد از خرید
    logMessage('📧 بررسی پیامک 6، 12 و 18 ماه بعد از خرید...');
    
    $sixTwelveMonthCount = 0;
    foreach ($customers as $customer) {
        if (empty($customer['purchase_date'])) continue;
        
        try {
            $purchaseParts = explode('/', $customer['purchase_date']);
            if (count($purchaseParts) === 3) {
                $purchaseYear = (int)$purchaseParts[0];
                $purchaseMonth = (int)$purchaseParts[1];
                $purchaseDay = (int)$purchaseParts[2];
                
                $gregorianPurchase = jalaliToGregorian($purchaseYear, $purchaseMonth, $purchaseDay);
                $purchaseTimestamp = mktime(0, 0, 0, $gregorianPurchase['month'], $gregorianPurchase['day'], $gregorianPurchase['year']);
                
                // بررسی 6 ماه
                $reminder6Month = strtotime('+6 months', $purchaseTimestamp);
                $reminder6MonthStr = date('Y-m-d', $reminder6Month);
                
                // بررسی 12 ماه
                $reminder12Month = strtotime('+12 months', $purchaseTimestamp);
                $reminder12MonthStr = date('Y-m-d', $reminder12Month);
                
                // بررسی 18 ماه
                $reminder18Month = strtotime('+18 months', $purchaseTimestamp);
                $reminder18MonthStr = date('Y-m-d', $reminder18Month);
                
                // اگر امروز 6، 12 یا 18 ماه بعد است
                if ($reminder6MonthStr == $currentDate || $reminder12MonthStr == $currentDate || $reminder18MonthStr == $currentDate) {
                    $monthType = '';
                    if ($reminder6MonthStr == $currentDate) $monthType = '6';
                    elseif ($reminder12MonthStr == $currentDate) $monthType = '12';
                    elseif ($reminder18MonthStr == $currentDate) $monthType = '18';
                    
                    logMessage("📬 ارسال پیامک {$monthType} ماه برای: {$customer['name']} ({$customer['phone']})");
                    $result = $smsHelper->sendFollowUp($customer['name'], $customer['phone'], '6_12month');
                    
                    if (isset($result['error'])) {
                        logMessage("❌ خطا در ارسال پیامک {$monthType} ماه: " . $result['error']);
                    } else {
                        logMessage("✅ پیامک {$monthType} ماه ارسال شد");
                        $sixTwelveMonthCount++;
                    }
                }
            }
        } catch (Exception $e) {
            logMessage("⚠️ خطا در پردازش تاریخ: " . $e->getMessage());
        }
    }
    
    logMessage("📊 تعداد پیامک‌های 6/12/18 ماه ارسال شده: {$sixTwelveMonthCount}");
    
    logMessage('=== پایان پردازش پیامک‌های دوره‌ای ===');
    
} catch (Exception $e) {
    logMessage('❌ خطای کلی: ' . $e->getMessage());
    Utils::logSystem('Cron SMS error: ' . $e->getMessage(), 'error');
}
?>

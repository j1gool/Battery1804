<?php
/**
 * SMS Helper برای سیستم battery-1804.ir
 * ادغام سرویس پیامکی با سیستم اصلی
 * 
 * @author Battery 1804 Team
 * @version 1.0.0
 * @date 2024-12-01
 */

require_once __DIR__ . '/../sms_service/src/SMSService.php';

class SMSHelper
{
    private $sms;
    private $enabled;

    public function __construct()
    {
        // تنظیمات SMS از config
        $this->enabled = defined('SMS_ENABLED') ? SMS_ENABLED : false;
        
        if ($this->enabled) {
            // در نسخه جدید REST API، احراز هویت از طریق Token در آدرس API انجام می‌شود
            $this->sms = new SMSService();
        }
    }

    /**
     * ارسال پیامک خوش‌آمدگویی معرف جدید
     * 
     * @param string $referrerName نام معرف
     * @param string $referralCode کد اختصاصی معرف
     * @param string $phone شماره تلفن معرف
     * @return array نتیجه ارسال
     */
    public function sendReferrerWelcome($referrerName, $referralCode, $phone)
    {
        if (!$this->enabled) {
            return ['error' => 'SMS service is disabled'];
        }

        try {
            $pattern = defined('SMS_PATTERN_WELCOME') ? SMS_PATTERN_WELCOME : '394621';
            return $this->sms->sendPattern($phone, $pattern, [$referrerName, $referralCode]);
        } catch (Exception $e) {
            Utils::logSystem("خطا در ارسال پیامک خوش‌آمدگویی معرف: " . $e->getMessage(), 'sms_error');
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * ارسال پیامک تبریک خرید مشتری
     * 
     * @param string $customerName نام مشتری
     * @param string $phone شماره تلفن مشتری
     * @return array نتیجه ارسال
     */
    public function sendPurchaseCongratulation($customerName, $phone)
    {
        if (!$this->enabled) {
            return ['error' => 'SMS service is disabled'];
        }

        try {
            $pattern = defined('SMS_PATTERN_PURCHASE') ? SMS_PATTERN_PURCHASE : '374183';
            return $this->sms->sendPattern($phone, $pattern, [$customerName]);
        } catch (Exception $e) {
            Utils::logSystem("خطا در ارسال پیامک تبریک خرید: " . $e->getMessage(), 'sms_error');
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * ارسال پیامک تبریک تولد
     * 
     * @param string $customerName نام مشتری
     * @param string $phone شماره تلفن مشتری
     * @return array نتیجه ارسال
     */
    public function sendBirthdayWishes($customerName, $phone)
    {
        if (!$this->enabled) {
            return ['error' => 'SMS service is disabled'];
        }

        try {
            $pattern = defined('SMS_PATTERN_BIRTHDAY') ? SMS_PATTERN_BIRTHDAY : '371876';
            return $this->sms->sendPattern($phone, $pattern, [$customerName]);
        } catch (Exception $e) {
            Utils::logSystem("خطا در ارسال پیامک تبریک تولد: " . $e->getMessage(), 'sms_error');
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * ارسال پیامک امتیاز معرف جدید
     * 
     * @param string $referrerName نام معرف
     * @param string $phone شماره تلفن معرف
     * @return array نتیجه ارسال
     */
    public function sendNewReferralPoints($referrerName, $phone)
    {
        if (!$this->enabled) {
            return ['error' => 'SMS service is disabled'];
        }

        try {
            $pattern = defined('SMS_PATTERN_NEW_REFERRAL') ? SMS_PATTERN_NEW_REFERRAL : '362838';
            return $this->sms->sendPattern($phone, $pattern, [$referrerName]);
        } catch (Exception $e) {
            Utils::logSystem("خطا در ارسال پیامک امتیاز معرف جدید: " . $e->getMessage(), 'sms_error');
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * ارسال پیامک پیگیری
     * 
     * @param string $customerName نام مشتری
     * @param string $phone شماره تلفن مشتری
     * @param string $period دوره پیگیری (3month, 6_12month)
     * @return array نتیجه ارسال
     */
    public function sendFollowUp($customerName, $phone, $period = '3month')
    {
        if (!$this->enabled) {
            return ['error' => 'SMS service is disabled'];
        }

        try {
            $patternMap = [
                '3month' => defined('SMS_PATTERN_3MONTH') ? SMS_PATTERN_3MONTH : '358358',
                '6_12month' => defined('SMS_PATTERN_6_12MONTH') ? SMS_PATTERN_6_12MONTH : '362833'
            ];

            $pattern = $patternMap[$period] ?? $patternMap['3month'];
            return $this->sms->sendPattern($phone, $pattern, [$customerName]);
        } catch (Exception $e) {
            Utils::logSystem("خطا در ارسال پیامک پیگیری: " . $e->getMessage(), 'sms_error');
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * ارسال پیامک سفارشی
     * 
     * @param string $phone شماره تلفن
     * @param string $message متن پیام
     * @return array نتیجه ارسال
     */
    public function sendCustom($phone, $message)
    {
        if (!$this->enabled) {
            return ['error' => 'SMS service is disabled'];
        }

        try {
            return $this->sms->sendSimple($phone, $message);
        } catch (Exception $e) {
            Utils::logSystem("خطا در ارسال پیامک سفارشی: " . $e->getMessage(), 'sms_error');
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * بررسی وضعیت سرویس SMS
     * 
     * @return bool آیا سرویس فعال است
     */
    public function isEnabled()
    {
        return $this->enabled;
    }

    /**
     * دریافت موجودی حساب SMS
     * 
     * @return array موجودی حساب
     */
    public function getCredit()
    {
        if (!$this->enabled) {
            return ['error' => 'SMS service is disabled'];
        }

        try {
            return $this->sms->getCredit();
        } catch (Exception $e) {
            Utils::logSystem("خطا در دریافت موجودی SMS: " . $e->getMessage(), 'sms_error');
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * ارسال پیامک در پس‌زمینه (بدون انتظار)
     * 
     * @param string $phone شماره تلفن
     * @param string $pattern کد الگو
     * @param array $params پارامترهای الگو
     */
    public function sendAsync($phone, $pattern, $params = [])
    {
        if (!$this->enabled) {
            return;
        }

        // در پس‌زمینه ارسال کن (بدون انتظار برای پاسخ)
        register_shutdown_function(function() use ($phone, $pattern, $params) {
            try {
                $this->sms->sendPattern($phone, $pattern, $params);
            } catch (Exception $e) {
                Utils::logSystem("خطا در ارسال پیامک پس‌زمینه: " . $e->getMessage(), 'sms_error');
            }
        });
    }

    /**
     * ارسال هشدار تسویه حساب به مدیریت
     * 
     * Pattern: 388755
     * متن: "مدیر عزیز ، معرف {0} با منیجیر {1} به 10 فروشش رسید ، سیستم رو چک کن و هماهنگی های لازم رو انجام بده باطری سیار 1804"
     * 
     * اگر معرف باشه: {0} = نام معرف، {1} = نام منیجر
     * اگر منیجر باشه (فروش مستقیم): {0} = نام منیجر، {1} = نام منیجر (همون)
     * 
     * @param string $referrerName نام معرف (یا نام منیجر در فروش مستقیم)
     * @param string $managerName نام منیجر (یا نام منیجر در فروش مستقیم)
     * @param int $pendingCount تعداد فروش‌های در انتظار (برای لاگ و گزارش)
     * @return array نتیجه ارسال
     */
    public function sendSettlementAlert($referrerName, $managerName, $pendingCount)
    {
        if (!$this->enabled) {
            return ['error' => 'SMS service is disabled'];
        }

        try {
            $pattern = defined('SMS_PATTERN_SETTLEMENT_ALERT') ? SMS_PATTERN_SETTLEMENT_ALERT : '';
            $adminPhone = defined('SETTLEMENT_ALERT_ADMIN_PHONE') ? SETTLEMENT_ALERT_ADMIN_PHONE : '';

            if (empty($pattern) || $pattern === 'XXXXXX') {
                Utils::logSystem("الگوی پیامک هشدار تسویه تنظیم نشده است. لطفاً SMS_PATTERN_SETTLEMENT_ALERT را در config.php تنظیم کنید.", 'sms_warning');
                return ['error' => 'Pattern not configured'];
            }

            if (empty($adminPhone)) {
                Utils::logSystem("شماره تلفن مدیریت برای دریافت هشدار تسویه تنظیم نشده است.", 'sms_warning');
                return ['error' => 'Admin phone not configured'];
            }

            // پارامترهای الگو: {0} = نام معرف، {1} = نام منیجر
            // در فروش مستقیم: هر دو = نام منیجر
            $params = [$referrerName, $managerName];

            $result = $this->sms->sendPattern($adminPhone, $pattern, $params);
            $formattedCount = number_format((int)$pendingCount);
            Utils::logSystem("هشدار تسویه ارسال شد - معرف: '{$referrerName}'، منیجر: '{$managerName}'، تعداد فروش معوق: {$formattedCount}", 'sms_settlement');
            
            return $result;
        } catch (Exception $e) {
            Utils::logSystem("خطا در ارسال هشدار تسویه حساب: " . $e->getMessage(), 'sms_error');
            return ['error' => $e->getMessage()];
        }
    }
}

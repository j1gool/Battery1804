<?php
/**
 * Melipayamak SMS Service - REST API Version
 * سرویس پیامکی ملی پیامک برای پروژه battery-1804.ir
 * نسخه جدید: استفاده از REST API به جای SOAP
 * 
 * @author Battery 1804 Team
 * @version 2.0.0
 * @date 2024-12-25
 */

class SMSService
{
    /**
     * آدرس API جدید ملی پیامک (Shared Service)
     */
    private $apiUrl = 'https://console.melipayamak.com/api/send/shared/1cb6709c296547ab8a9040591b1054ee';
    
    /**
     * مسیر فایل لاگ
     */
    private $logFile;

    /**
     * سازنده کلاس SMS Service
     */
    public function __construct()
    {
        $this->logFile = __DIR__ . '/../logs/sms.log';
        
        // ایجاد فولدر logs اگر وجود ندارد
        $this->ensureLogDirectory();
    }

    /**
     * ارسال پیامک براساس الگو (Pattern-Based) با REST API جدید
     * 
     * @param string $to شماره تلفن مقصد
     * @param string $bodyId کد الگوی پیامک
     * @param array $args آرایه پارامترهای الگو
     * @return array نتیجه ارسال
     */
    public function sendPattern($to, $bodyId, $args = [])
    {
        try {
            // آماده‌سازی Payload
            $payload = [
                'bodyId' => $bodyId,
                'to'     => $to,
                'args'   => $args
            ];

            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

            // ارسال درخواست با cURL
            $ch = curl_init($this->apiUrl);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($json)
            ]);

            $result = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            // پردازش پاسخ
            if ($curlError) {
                $decoded = ['error' => $curlError, 'httpCode' => $httpCode];
            } else {
                $decoded = json_decode($result, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $decoded = ['error' => 'Invalid JSON response', 'raw' => $result];
                }
            }

            // لاگ‌گیری
            $this->logSend($to, $bodyId, $args, $decoded, $curlError);
            
            return $decoded;
            
        } catch (Exception $e) {
            $errorResult = ['error' => $e->getMessage(), 'code' => $e->getCode()];
            $this->logSend($to, $bodyId, $args, $errorResult, $e->getMessage());
            return $errorResult;
        }
    }

    /**
     * ارسال پیامک ساده (بدون الگو)
     * توجه: در نسخه جدید REST API، ارسال ساده به روش قدیمی ممکن نیست
     * 
     * @param string $to شماره تلفن مقصد
     * @param string $message متن پیام
     * @return array نتیجه ارسال
     */
    public function sendSimple($to, $message)
    {
        return [
            'error' => 'ارسال ساده در نسخه جدید REST API پشتیبانی نمی‌شود. لطفاً از الگوها استفاده کنید.',
            'code' => -1
        ];
    }

    /**
     * دریافت وضعیت پیامک ارسالی
     * توجه: در نسخه جدید REST API، این متد نیاز به پیاده‌سازی جداگانه دارد
     * 
     * @param string $recId شناسه دریافت پیامک
     * @return array وضعیت پیامک
     */
    public function getStatus($recId)
    {
        return [
            'error' => 'دریافت وضعیت در نسخه جدید REST API پیاده‌سازی نشده است.',
            'code' => -1
        ];
    }

    /**
     * دریافت موجودی حساب
     * توجه: در نسخه جدید REST API، این متد نیاز به پیاده‌سازی جداگانه دارد
     * 
     * @return array موجودی حساب
     */
    public function getCredit()
    {
        return [
            'error' => 'دریافت موجودی در نسخه جدید REST API پیاده‌سازی نشده است.',
            'code' => -1
        ];
    }

    /**
     * لاگ‌گیری ارسال پیامک
     * 
     * @param string $to شماره مقصد
     * @param string $bodyId کد الگو
     * @param array $args آرایه پارامترها
     * @param array $result نتیجه
     * @param string $curlError خطای cURL (اگر وجود داشته باشد)
     */
    private function logSend($to, $bodyId, $args, $result, $curlError = '')
    {
        $line = sprintf(
            "[%s] SEND | TO:%s | BodyID:%s | Args:%s | Result:%s | CurlError:%s\n",
            date('Y-m-d H:i:s'),
            $to,
            $bodyId,
            json_encode($args, JSON_UNESCAPED_UNICODE),
            json_encode($result, JSON_UNESCAPED_UNICODE),
            $curlError
        );
        file_put_contents($this->logFile, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * اطمینان از وجود فولدر logs
     */
    private function ensureLogDirectory()
    {
        $logDir = dirname($this->logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
    }

    /**
     * دریافت اطلاعات الگوهای موجود - نسخه نهایی باتری سیار 1804
     * 
     * @return array لیست الگوهای تعریف شده
     */
    public static function getPatterns()
    {
        return [
            '374176' => [
                'name' => 'عضویت / معرف باشگاه مشتریان',
                'description' => 'ارسال هنگام ثبت فاکتور مشتری معرف',
                'text' => '{0} عزیز، ورود شما به جمع دعوت‌کننده‌های باطری سیار 1804 را خوش‌آمد می‌گوییم! یادت نره با هر ۵ معرفی ۷۰۰ هزار تومان جایزه می‌گیری از ما! برای دریافت جایزه نقدی می‌تونی به فروشگاه باطری رضا حسنی هم مراجعه بکنی.',
                'params' => ['{0}' => 'نام معرف']
            ],
            '371876' => [
                'name' => 'تبریک تولد',
                'description' => 'ارسال در روز تولد مشتری',
                'text' => 'همراه عزیز {0}، باطری سیار 1804 تولد شما را تبریک گفته و سالی پر از اتفاقات خوب برای شما آرزومند است. باطری سیار 1804 در کنار شماست.',
                'params' => ['{0}' => 'نام مشتری']
            ],
            '358357' => [
                'name' => 'تبریک خرید',
                'description' => 'ارسال بعد از خرید مشتری',
                'text' => '{0} عزیز، از خرید شما متشکریم امیدواریم محصولمان همیشه رضایت‌بخش باشد. همراهتان هستیم در هر زمان و مکان باطری سیار 1804',
                'params' => ['{0}' => 'نام مشتری']
            ],
            '362838' => [
                'name' => 'امتیاز معرف جدید',
                'description' => 'ارسال بعد از خرید معرفی‌شده',
                'text' => '{0} عزیز، امتیاز معرف جدیدی با کد معرف شما در سیستم باتری سیار 1804 ثبت گردید. شما یک قدم به هدیه‌ی ویژه نزدیک‌تر شده‌اید! ۵ معرفی = ۷ میلیون ریال کارت هدیه ویژه، ۱۰ معرفی = ۲۰ میلیون ریال کارت هدیه طلایی. باتری سیار 1804 همیشه همراه شما.',
                'params' => ['{0}' => 'نام معرف']
            ],
            '362833' => [
                'name' => 'یادآوری ۶ یا ۱۲ ماه پس از خرید',
                'description' => 'ارسال در بازه‌های 6 یا 12 ماه',
                'text' => '{0} عزیز، هدیه‌ی ویژه برای شما 💛 باتری ۱۸۰۴ تجربه‌ی خوبتان را با دیگران به اشتراک بگذارید و پاداش بگیرید. ۵ معرفی = ۷۰۰ هزار تومان کارت هدیه.',
                'params' => ['{0}' => 'نام مشتری']
            ],
            '358358' => [
                'name' => 'یادآوری ۳ ماه پس از خرید',
                'description' => 'ارسال سه ماه پس از خرید',
                'text' => '{0} عزیز، هدیه‌ی ویژه برای شما: تجربه‌ی خوبتان را با دیگران به اشتراک بگذارید و از ما هدیه نقدی دریافت کنید. ۵ معرفی = ۷۰۰ هزار تومان کارت هدیه، ۱۰ معرفی = ۲ میلیون تومان کارت هدیه. باتری سیار ۱۸۰۴.',
                'params' => ['{0}' => 'نام مشتری']
            ]
        ];
    }
}

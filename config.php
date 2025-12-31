<?php
$composerAutoload = __DIR__ . '/vendor/autoload.php';
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
}

/*============================
|=            DB            =
============================*/
define('DB_HOST', 'localhost');
define('DB_NAME', 'battery1804');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/*============================
|=        Peik API            =
============================*/
// API URL for the customer club service
// پیک API - به صورت خودکار لوکال یا پروداکشن را تشخیص می‌دهد
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$isLocalEnvironment = (
    strpos($host, '.test') !== false ||
    strpos($host, 'localhost') !== false ||
    strpos($host, '127.0.0.1') !== false
);
$defaultPeikApiUrl = $isLocalEnvironment 
    ? 'http://peik-1804.test/api' 
    : 'https://peik-1804.ir/api';
define('PEIK_API_URL', getenv('PEIK_API_URL') ?: $defaultPeikApiUrl);


/*============================
|=          General           =
============================*/
define('SITE_NAME', 'سیستم مدیریت مشتری - باطری سیار 1804');

// Error reporting configuration

define('ACCOUNTING_EMAIL_TO', 'jigoolwow@gmail.com');
define('ACCOUNTING_EMAIL_FROM', 'info@battery-1804.ir');
define('ACCOUNTING_EMAIL_FROM_NAME', 'گزارش حسابداری باتری 1804');
define('SMTP_HOST', 'mail.battery-1804.ir');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'info@battery-1804.ir');
define('SMTP_PASSWORD', 'aliakbar0085');
define('SMTP_ENCRYPTION', null);
/*============================
|=       Domain Config        =
============================*/
// 🔒 Guaranteed fix for URL generation across all environments
// Works on localhost, sub-folders, and live hosting

// Production domain
define('PRODUCTION_DOMAIN', 'battery-1804.ir');

// Protocol detection
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';

// Host detection
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

// Detect subfolder (if project inside a directory)
$script_dir = dirname($_SERVER['SCRIPT_NAME']);
$script_dir = str_replace('\\', '/', $script_dir);
$script_dir = ($script_dir === '/' ? '' : $script_dir);

// 🩺 Remove any repeated domain fragments (prevents /domain/domain issues)
// Only remove if host appears in the path (for cases like /domain.com/domain.com)
if ($host !== 'localhost' && $host !== '127.0.0.1') {
    $script_dir = preg_replace('/' . preg_quote($host, '/') . '/i', '', $script_dir);
}

// Only remove domain from script_dir if we're on production domain, not localhost or .test domains
// .test domains are for local development and should be treated like localhost
if (($host === PRODUCTION_DOMAIN || strpos($host, PRODUCTION_DOMAIN) !== false) && 
    strpos($host, '.test') === false && 
    $host !== 'localhost' && 
    $host !== '127.0.0.1') {
    $script_dir = str_replace('/' . PRODUCTION_DOMAIN, '', $script_dir);
    $script_dir = str_replace(PRODUCTION_DOMAIN . '/', '', $script_dir);
    $script_dir = str_replace('/' . PRODUCTION_DOMAIN . '/', '', $script_dir);
}

// 🔧 Fix: Remove project folder name from path if virtual host is misconfigured
// Only remove if accessing via battery-1804 domain AND script_dir contains /battery-1804
// This handles cases where virtual host points to www root instead of project root
if ((strpos($host, 'battery-1804.test') !== false || strpos($host, 'battery-1804.ir') !== false)) {
    // Check if script_dir starts with /battery-1804 (virtual host misconfigured)
    if (strpos($script_dir, '/battery-1804') === 0) {
        $script_dir = str_replace('/battery-1804', '', $script_dir);
    }
    // Also handle if it appears anywhere else in the path
    $script_dir = preg_replace('#/battery-1804/#', '/', $script_dir);
    $script_dir = rtrim($script_dir, '/');
}

// Build final base URL
$base_url = rtrim($protocol . $host . $script_dir, '/');

// ✅ Export as constant for global use
define('BASE_URL', $base_url);

// For backward compatibility
define('CUSTOM_DOMAIN', '');
define('DEFAULT_TIMEZONE', 'Asia/Tehran');
date_default_timezone_set(DEFAULT_TIMEZONE);
define('ROOT_PATH', dirname(__FILE__));
define('LOG_PATH', ROOT_PATH . '/logs/');

if (!is_dir(LOG_PATH)) {
    mkdir(LOG_PATH, 0755, true);
}

define('STORAGE_PATH', ROOT_PATH . '/storage/');
define('REPORTS_PATH', STORAGE_PATH . 'reports/');
define('ACCOUNTING_LOG_PATH', STORAGE_PATH . 'logs/');

foreach ([STORAGE_PATH, REPORTS_PATH, ACCOUNTING_LOG_PATH] as $path) {
    if (!is_dir($path)) {
        mkdir($path, 0755, true);
    }
}


/*============================
|=          URL Helper         =
============================*/
/**
 * Generate dynamic URLs for the application
 * @param string $path - The path relative to base URL
 * @param array $params - Query parameters
 * @return string - Complete URL
 */
function url($path = '', $params = []) {
    $url = BASE_URL;
    if (!empty($path)) {
        $url .= '/' . ltrim($path, '/');
    }
    if (!empty($params)) {
        $url .= '?' . http_build_query($params);
    }
    return $url;
}

/**
 * Generate asset URLs (CSS, JS, images)
 * @param string $asset - Asset path relative to base
 * @return string - Complete asset URL
 */
function asset($asset) {
    return BASE_URL . '/' . ltrim($asset, '/');
}

/**
 * Redirect to a URL
 * @param string $path - Path to redirect to
 * @param array $params - Query parameters
 */
function redirect($path = '', $params = []) {
    header('Location: ' . url($path, $params));
    exit();
}

/**
 * Get current domain info
 * @return array - Domain information
 */
function getDomainInfo() {
    return [
        'base_url' => BASE_URL,
        'custom_domain' => CUSTOM_DOMAIN,
        'production_domain' => PRODUCTION_DOMAIN,
        'is_custom' => !empty(CUSTOM_DOMAIN),
        'is_production' => isProduction(),
        'protocol' => parse_url(BASE_URL, PHP_URL_SCHEME),
        'host' => parse_url(BASE_URL, PHP_URL_HOST),
        'path' => parse_url(BASE_URL, PHP_URL_PATH) ?: ''
    ];
}

/**
 * Check if running in production environment
 * @return bool
 */
function isProduction() {
    return (strpos(BASE_URL, PRODUCTION_DOMAIN) !== false);
}

/**
 * Check if running on localhost
 * @return bool
 */
function isLocalhost() {
    return (
        strpos($_SERVER['HTTP_HOST'], 'localhost') !== false ||
        strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false
    );
}

/**
 * Generate AJAX URLs
 * @param string $file - AJAX file name (without .php)
 * @param array $params - Query parameters
 * @return string - Complete AJAX URL
 */
function ajaxUrl($file, $params = []) {
    return url('ajax/' . $file . '.php', $params);
}

/**
 * Generate page URLs with common pages
 * @param string $page - Page name
 * @param array $params - Query parameters
 * @return string - Complete page URL
 */
function pageUrl($page, $params = []) {
    $commonPages = [
        'dashboard' => 'dashboard.php',
        'login' => 'login.php',
        'logout' => 'logout.php',
        'customers' => 'customers.php',
        'collaborators' => 'collaborators.php',
        'organizations' => 'organizations.php',
        'reports' => 'reports.php',
        'settings' => 'settings.php',
        'customer_history' => 'customer_history.php'
    ];
    
    $file = $commonPages[$page] ?? $page . '.php';
    return url($file, $params);
}


/*========================================
|=            Database (PDO)            =
========================================*/
class Database
{
    private static $instance = null;
    private $connection;
    private $statement;

    private function __construct()
    {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $this->connection = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            $this->logError("خطا در اتصال به پایگاه داده: " . $e->getMessage());
            die("خطا در اتصال به پایگاه داده. لطفاً با مدیر سیستم تماس بگیرید.");
        }
    }

    public static function getInstance()
    {
        if (self::$instance === null) self::$instance = new self();
        return self::$instance;
    }

    public function query($query, $params = [])
    {
        try {
            $this->statement = $this->connection->prepare($query);
            $this->statement->execute($params);
            return $this;
        } catch (PDOException $e) {
            $this->logError("خطا در اجرای کوئری: " . $e->getMessage() . "\nکوئری: " . $query . "\nParams: " . json_encode($params));
            throw $e;
        }
    }

    public function getAll() { return $this->statement->fetchAll(); }
    public function getOne() { return $this->statement->fetch(); }
    public function rowCount() { return $this->statement->rowCount(); }
    public function lastInsertId() { return $this->connection->lastInsertId(); }
    public function beginTransaction() { $this->connection->beginTransaction(); }
    public function commit() { $this->connection->commit(); }
    public function rollback() { $this->connection->rollBack(); }
    public function inTransaction() { return $this->connection->inTransaction(); }

    private function logError($error)
    {
        $timestamp = date('Y-m-d H:i:s');
        file_put_contents(LOG_PATH . 'db_errors.log', "[$timestamp] $error" . PHP_EOL, FILE_APPEND);
    }
}

/*========================================
|=             Settings             =
========================================*/
class Settings
{
    private static $settings = null;

    public static function load()
    {
        if (self::$settings === null) {
            self::$settings = [];
            try {
                $db = Database::getInstance();
                $db->query("SELECT setting_key, setting_value FROM settings");
                foreach ($db->getAll() as $row) {
                    self::$settings[$row['setting_key']] = $row['setting_value'];
                }
            } catch (Exception $e) {
                // In case of error, default values will be used via get()
            }
        }
    }

    public static function get($key, $default = '')
    {
        self::load();
        return isset(self::$settings[$key]) ? self::$settings[$key] : $default;
    }

    public static function set($key, $value, $description = null)
    {
        try {
            $db = Database::getInstance();

            $db->query("SELECT id FROM settings WHERE setting_key = :key", ['key' => $key]);
            $exists = $db->rowCount() > 0;

            if ($exists) {
                $db->query(
                    "UPDATE settings SET setting_value = :value WHERE setting_key = :key",
                    ['key' => $key, 'value' => $value]
                );
            } else {
                $db->query(
                    "INSERT INTO settings (setting_key, setting_value, description) VALUES (:key, :value, :desc)",
                    ['key' => $key, 'value' => $value, 'desc' => $description]
                );
            }

            if (self::$settings !== null) self::$settings[$key] = $value;
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    public static function getAll()
    {
        self::load();
        return self::$settings;
    }
}

/*========================================
|=            Jalali Date             =
========================================*/
class JalaliDate
{
    public static function toJalali($date, $format = 'Y/m/d')
    {
        if (empty($date) || $date === '0000-00-00' || $date === null) {
            return '-';
        }
        
        // اگر تاریخ قبلاً شمسی است، همان را برگردان
        if (preg_match('/^\d{4}\/\d{2}\/\d{2}$/', $date)) {
            return $date;
        }
        
        // اگر تاریخ میلادی است، آن را به شمسی تبدیل کن
        try {
            $dateObj = new DateTime($date);
            $g_y = (int)$dateObj->format('Y');
            $g_m = (int)$dateObj->format('m');
            $g_d = (int)$dateObj->format('d');
            self::gregorianToJalali($g_y, $g_m, $g_d, $j_y, $j_m, $j_d);
            
            if ($format === 'Y/m/d') {
                 return sprintf('%04d/%02d/%02d', $j_y, $j_m, $j_d);
            }
            return $j_y . '/' . $j_m . '/' . $j_d;
        } catch (Exception $e) {
            return '-';
        }
    }
    
    public static function today($format = 'Y/m/d')
    {
        self::gregorianToJalali(date('Y'), date('m'), date('d'), $j_y, $j_m, $j_d);
         if ($format === 'Y/m/d') {
             return sprintf('%04d/%02d/%02d', $j_y, $j_m, $j_d);
         }
        return $j_y . '/' . $j_m . '/' . $j_d;
    }

    public static function toGregorian($jalaliDate, $format = 'Y-m-d')
    {
        if (empty($jalaliDate)) {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $jalaliDate)) {
            return $jalaliDate;
        }

        if (!preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $jalaliDate, $matches)) {
            return null;
        }

        self::jalaliToGregorian(
            (int)$matches[1],
            (int)$matches[2],
            (int)$matches[3],
            $g_y,
            $g_m,
            $g_d
        );

        if ($format === 'Y-m-d') {
            return sprintf('%04d-%02d-%02d', $g_y, $g_m, $g_d);
        }

        return $g_y . '-' . $g_m . '-' . $g_d;
    }

    private static function gregorianToJalali($g_y, $g_m, $g_d, &$j_y, &$j_m, &$j_d)
    {
        $gdm = [31,28,31,30,31,30,31,31,30,31,30,31];
        $jdm = [31,31,31,31,31,31,30,30,30,30,30,29];
        $gy = $g_y - 1600; $gm = $g_m - 1; $gd = $g_d - 1;
        $g_day_no = 365*$gy + floor(($gy+3)/4) - floor(($gy+99)/100) + floor(($gy+399)/400);
        for ($i=0; $i<$gm; ++$i) $g_day_no += $gdm[$i];
        if ($gm>1 && (($gy%4==0 && $gy%100!=0) || ($gy%400==0))) $g_day_no++;
        $g_day_no += $gd;
        $j_day_no = $g_day_no - 79;
        $j_np = floor($j_day_no / 12053);
        $j_day_no %= 12053;
        $jy = 979 + 33*$j_np + 4*floor($j_day_no/1461);
        $j_day_no %= 1461;
        if ($j_day_no >= 366) {
            $jy += floor(($j_day_no-1)/365);
            $j_day_no = ($j_day_no-1)%365;
        }
        for ($i=0; $i<11 && $j_day_no >= $jdm[$i]; ++$i) $j_day_no -= $jdm[$i];
        $j_y = $jy; $j_m = $i+1; $j_d = $j_day_no+1;
    }

    private static function jalaliToGregorian($j_y, $j_m, $j_d, &$g_y, &$g_m, &$g_d)
    {
        $gdm = [31,28,31,30,31,30,31,31,30,31,30,31];
        $jdm = [31,31,31,31,31,31,30,30,30,30,30,29];
        $jy = $j_y - 979;
        $jm = $j_m - 1;
        $jd = $j_d - 1;

        $j_day_no = 365*$jy + intdiv($jy, 33)*8 + intdiv(($jy%33 + 3), 4);
        for ($i=0; $i<$jm; ++$i) {
            $j_day_no += $jdm[$i];
        }
        $j_day_no += $jd;

        $g_day_no = $j_day_no + 79;
        $g_y = 1600 + 400 * intdiv($g_day_no, 146097);
        $g_day_no = $g_day_no % 146097;

        $leap = true;
        if ($g_day_no >= 36525) {
            $g_day_no--;
            $g_y += 100 * intdiv($g_day_no, 36524);
            $g_day_no = $g_day_no % 36524;

            if ($g_day_no >= 365) {
                $g_day_no++;
            } else {
                $leap = false;
            }
        }

        $g_y += 4 * intdiv($g_day_no, 1461);
        $g_day_no = $g_day_no % 1461;

        if ($g_day_no >= 366) {
            $leap = false;
            $g_day_no--;
            $g_y += intdiv($g_day_no, 365);
            $g_day_no = $g_day_no % 365;
        }

        for ($i=0; $i<11 && $g_day_no >= $gdm[$i]; ++$i) {
            $g_day_no -= $gdm[$i];
        }

        $g_m = $i + 1;
        $g_d = $g_day_no + 1;
    }
}

/*========================================
|=               Utils               =
========================================*/
class Utils
{
    public static function sanitize($data)
    {
        if (is_array($data)) {
            return array_map('Utils::sanitize', $data);
        }
        return htmlspecialchars(trim(isset($data) ? $data : ''), ENT_QUOTES, 'UTF-8');
    }

    public static function createAlert($message, $type = 'info')
    {
        return '<div class="alert alert-' . $type . ' alert-dismissible fade show" role="alert">'
            . $message .
            '<button type="button" class="close" data-dismiss="alert" aria-label="Close">'
            . '<span aria-hidden="true">&times;</span>'
            . '</button></div>';
    }

    public static function generateCSRFToken()
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function validateCSRFToken($token)
    {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    
    public static function logSystem($message, $level = 'info', $context = null)
    {
        $logFile = ROOT_PATH . '/errors.log';
        $timestamp = date('Y-m-d H:i:s');
        
        // Handle context (can be string, array, or null)
        $contextStr = '';
        if ($context !== null) {
            if (is_array($context)) {
                $contextStr = " [Context: " . json_encode($context, JSON_UNESCAPED_UNICODE) . "]";
            } else {
                $contextStr = " [User: {$context}]";
            }
        }
        
        $logMessage = "[{$timestamp}] [{$level}] {$message}{$contextStr}" . PHP_EOL;
        file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * لاگ‌گیری مخصوص پورسانت‌ها
     */
    public static function logCommission($message, $level = 'info', $userId = null, $commissionId = null)
    {
        $logFile = ROOT_PATH . '/logs/commission.log';
        
        // ایجاد فولدر logs اگر وجود ندارد
        if (!is_dir(dirname($logFile))) {
            mkdir(dirname($logFile), 0755, true);
        }
        
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[{$timestamp}] [{$level}] ";
        
        if ($userId !== null) {
            $logMessage .= "[User: {$userId}] ";
        }
        
        if ($commissionId !== null) {
            $logMessage .= "[Commission: {$commissionId}] ";
        }
        
        $logMessage .= $message . PHP_EOL;
        
        file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
        
        // همچنین در لاگ اصلی سیستم هم ثبت کن
        self::logSystem("COMMISSION: " . $message, $level, $userId);
    }
    
    /**
     * لاگ‌گیری خطاهای پورسانت
     */
    public static function logCommissionError($message, $userId = null, $commissionId = null)
    {
        self::logCommission($message, 'error', $userId, $commissionId);
    }
    
    /**
     * لاگ‌گیری موفقیت‌های پورسانت
     */
    public static function logCommissionSuccess($message, $userId = null, $commissionId = null)
    {
        self::logCommission($message, 'success', $userId, $commissionId);
    }
    
    /**
     * لاگ‌گیری اطلاعات پورسانت
     */
    public static function logCommissionInfo($message, $userId = null, $commissionId = null)
    {
        self::logCommission($message, 'info', $userId, $commissionId);
    }
    
    public static function validatePhone($phone)
    {
        return preg_match('/^09[0-9]{9}$/', $phone);
    }
    
    public static function validateNationalId($nationalId)
    {
        // Simple validation: only check if it contains exactly 10 digits
        return preg_match('/^[0-9]{10}$/', $nationalId);
    }
    
    /**
     * خروجی Excel از داده‌ها
     */
    public static function exportToExcel($data, $filename, $headers = [])
    {
        try {
            // ایجاد فایل CSV (ساده‌ترین روش)
            $csvFile = ROOT_PATH . '/exports/' . $filename . '.csv';
            
            // ایجاد فولدر exports اگر وجود ندارد
            if (!is_dir(dirname($csvFile))) {
                mkdir(dirname($csvFile), 0755, true);
            }
            
            $file = fopen($csvFile, 'w');
            
            // اضافه کردن BOM برای UTF-8
            fwrite($file, "\xEF\xBB\xBF");
            
            // نوشتن هدرها
            if (!empty($headers)) {
                fputcsv($file, $headers);
            } elseif (!empty($data)) {
                fputcsv($file, array_keys($data[0]));
            }
            
            // نوشتن داده‌ها
            foreach ($data as $row) {
                fputcsv($file, $row);
            }
            
            fclose($file);
            
            // تنظیم هدرهای دانلود
            header('Content-Type: application/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
            header('Content-Length: ' . filesize($csvFile));
            
            readfile($csvFile);
            
            // حذف فایل موقت
            unlink($csvFile);
            
            return true;
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در خروجی Excel: " . $e->getMessage(), 'export_error');
            return false;
        }
    }
    
    /**
     * خروجی PDF از HTML
     */
    public static function exportToPDF($html, $filename, $title = 'گزارش')
    {
        try {
            // استفاده از wkhtmltopdf یا TCPDF
            // اینجا یک پیاده‌سازی ساده با HTML به PDF
            
            $pdfFile = ROOT_PATH . '/exports/' . $filename . '.html';
            
            // ایجاد فولدر exports اگر وجود ندارد
            if (!is_dir(dirname($pdfFile))) {
                mkdir(dirname($pdfFile), 0755, true);
            }
            
            // ایجاد HTML کامل
            $fullHtml = '<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>' . htmlspecialchars($title) . '</title>
    <style>
        body { font-family: Tahoma, Arial, sans-serif; direction: rtl; }
        .header { text-align: center; margin-bottom: 20px; }
        .footer { text-align: center; margin-top: 20px; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: right; }
        th { background-color: #f2f2f2; }
        .print-button { display: none; }
        @media print {
            .print-button { display: none; }
            body { margin: 0; }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>' . htmlspecialchars($title) . '</h1>
        <p>تاریخ تولید: ' . date('Y/m/d H:i:s') . '</p>
    </div>
    
    ' . $html . '
    
    <div class="footer">
        <p>سیستم مدیریت مشتری - باطری سیار 1804</p>
    </div>
    
    <script>
        window.onload = function() {
            window.print();
        }
    </script>
</body>
</html>';
            
            file_put_contents($pdfFile, $fullHtml);
            
            // تنظیم هدرهای دانلود
            header('Content-Type: text/html; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.html"');
            header('Content-Length: ' . filesize($pdfFile));
            
            readfile($pdfFile);
            
            // حذف فایل موقت
            unlink($pdfFile);
            
            return true;
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در خروجی PDF: " . $e->getMessage(), 'export_error');
            return false;
        }
    }
    
    /**
     * ایجاد جدول HTML برای گزارش
     */
    public static function createReportTable($data, $headers = [], $title = 'گزارش')
    {
        if (empty($data)) {
            return '<p>هیچ داده‌ای برای نمایش وجود ندارد.</p>';
        }
        
        $html = '<div class="report-container">';
        $html .= '<h2>' . htmlspecialchars($title) . '</h2>';
        $html .= '<table class="report-table">';
        
        // هدرها
        if (!empty($headers)) {
            $html .= '<thead><tr>';
            foreach ($headers as $header) {
                $html .= '<th>' . htmlspecialchars($header) . '</th>';
            }
            $html .= '</tr></thead>';
        } elseif (!empty($data)) {
            $html .= '<thead><tr>';
            foreach (array_keys($data[0]) as $key) {
                $html .= '<th>' . htmlspecialchars($key) . '</th>';
            }
            $html .= '</tr></thead>';
        }
        
        // داده‌ها
        $html .= '<tbody>';
        foreach ($data as $row) {
            $html .= '<tr>';
            foreach ($row as $value) {
                $html .= '<td>' . htmlspecialchars($value) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody>';
        
        $html .= '</table>';
        $html .= '</div>';
        
        return $html;
    }
}

/*========================================
|=            Session/Auth            =
========================================*/
function sessionInit()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function isLoggedIn()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return !empty($_SESSION['user_id']);
}

if (!function_exists('redirect')) {
    function redirect($url)
    {
        header("Location: $url");
        exit();
    }
}

function checkAccess()
{
    if (!isLoggedIn()) {
        redirect('login.php');
    }
}

// Enhanced security functions - moved to Utils class

// sessionInit(); // حذف شد چون ممکن است session قبلاً شروع شده باشد

try {
    // Database and tables are assumed to exist.
} catch (PDOException $e) {
    Utils::logSystem("خطا در راه اندازی اولیه پایگاه داده: " . $e->getMessage(), 'error');
    die("خطا در راه اندازی اولیه پایگاه داده: " . $e->getMessage());
}

/*============================
||=        SMS API             =
======================== تمام کارها کامل شد!*/
// Melipayamak SMS Service Configuration
define('SMS_ENABLED', true); // فعال/غیرفعال کردن سرویس SMS
define('SMS_USERNAME', '09139541542'); // نام کاربری پنل ملی پیامک
define('SMS_PASSWORD', 'cabff6d7-9d62-4eb3-8d96-753227069621'); // API Key ملی پیامک

// SMS Pattern IDs - نسخه نهایی باتری سیار 1804
define('SMS_PATTERN_WELCOME', '394621'); // خوش‌آمد معرف جدید (نام، کد معرف)
define('SMS_PATTERN_BIRTHDAY', '371876'); // تبریک تولد
define('SMS_PATTERN_PURCHASE', '358357'); // تبریک خرید مشتری
define('SMS_PATTERN_NEW_REFERRAL', '362838'); // امتیاز معرف جدید
define('SMS_PATTERN_6_12MONTH', '362833'); // یادآوری ۶ یا ۱۲ ماه پس از خرید
define('SMS_PATTERN_3MONTH', '358358'); // یادآوری ۳ ماه پس از خرید
define('SMS_PATTERN_SETTLEMENT_ALERT', '388755'); // هشدار تسویه حساب به مدیریت

// تنظیمات هشدار تسویه حساب
define('SETTLEMENT_ALERT_THRESHOLD', 10000000); // (Legacy) آستانه مبلغی - برای سازگاری
define('SETTLEMENT_ALERT_ADMIN_PHONE', '09936179481'); // شماره تلفن مدیریت برای دریافت هشدارها
define('SETTLEMENT_COUNT_STEP', 5); // چند فروش یک‌بار پیامک هشدار ارسال شود (۵،۱۰،۱۵،...)
define('SETTLEMENT_DEFAULT_CHUNK', 5); // مقدار پیش‌فرض پیشنهاد تسویه (بزرگ‌ترین مضرب ۵)
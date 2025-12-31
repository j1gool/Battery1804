<?php
/**
 * کلاس مدیریت احراز هویت و دسترسی
 * سیستم مدیریت مشتری - باطری سیار 1804
 */
require_once dirname(dirname(__DIR__)) . '/config.php';

class Auth
{
    private static $securityService;
    
    /**
     * دریافت سرویس امنیتی
     */
    private static function getSecurityService()
    {
        if (self::$securityService === null) {
            self::$securityService = new SecurityService();
        }
        return self::$securityService;
    }
    
    /**
     * بررسی ورود کاربر
     */
    public static function isLoggedIn()
    {
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
    }
    
    /**
     * دریافت نقش کاربر فعلی
     */
    public static function getCurrentRole()
    {
        return $_SESSION['role'] ?? null;
    }
    
    /**
     * دریافت شناسه کاربر فعلی
     */
    public static function getCurrentUserId()
    {
        return $_SESSION['user_id'] ?? null;
    }
    
    /**
     * دریافت نام کاربر فعلی
     */
    public static function getCurrentUserName()
    {
        return $_SESSION['name'] ?? null;
    }
    
    /**
     * ورود کاربر
     */
    public static function login($username, $password)
    {
        try {
            $db = Database::getInstance();
            $securityService = self::getSecurityService();
            
            // دریافت IP و User Agent
            $ipAddress = self::getClientIP();
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            
            // جستجوی کاربر
            $db->query("
                SELECT id, username, password, name, role, is_active, last_login
                FROM users 
                WHERE username = :username AND is_active = 1
            ", ['username' => $username]);
            
            $user = $db->getOne();
            
            if (!$user) {
                // ثبت تلاش ورود ناموفق
                $securityService->logUserLogin(0, $username, $ipAddress, $userAgent, 'failed', 'کاربر یافت نشد');
                return [
                    'success' => false,
                    'message' => 'نام کاربری یا رمز عبور اشتباه است'
                ];
            }
            
            // بررسی رمز عبور
            if (!password_verify($password, $user['password'])) {
                // ثبت تلاش ورود ناموفق
                $securityService->logUserLogin($user['id'], $username, $ipAddress, $userAgent, 'failed', 'رمز عبور اشتباه');
                return [
                    'success' => false,
                    'message' => 'نام کاربری یا رمز عبور اشتباه است'
                ];
            }
            
            // بررسی فعال بودن کاربر
            if (!$user['is_active']) {
                $securityService->logUserLogin($user['id'], $username, $ipAddress, $userAgent, 'failed', 'حساب غیرفعال');
                return [
                    'success' => false,
                    'message' => 'حساب کاربری شما غیرفعال است'
                ];
            }
            
            // تنظیم Session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['login_time'] = time();
            
            // به‌روزرسانی آخرین ورود
            $db->query("
                UPDATE users 
                SET last_login = NOW() 
                WHERE id = :userId
            ", ['userId' => $user['id']]);
            
            // ثبت ورود موفق
            $securityService->logUserLogin($user['id'], $username, $ipAddress, $userAgent, 'success');
            
            return [
                'success' => true,
                'message' => 'ورود موفق',
                'user' => [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'name' => $user['name'],
                    'role' => $user['role']
                ]
            ];
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در ورود کاربر: " . $e->getMessage(), 'auth_error');
            return [
                'success' => false,
                'message' => 'خطا در سیستم ورود'
            ];
        }
    }
    
    /**
     * خروج کاربر
     */
    public static function logout()
    {
        try {
            $securityService = self::getSecurityService();
            
            // ثبت خروج
            if (self::isLoggedIn()) {
                $securityService->logSecurityEvent(
                    'user_logout',
                    'users',
                    self::getCurrentUserId(),
                    null,
                    null,
                    'low',
                    'خروج کاربر از سیستم'
                );
            }
            
            // پاک کردن Session
            session_unset();
            session_destroy();
            
            return true;
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در خروج کاربر: " . $e->getMessage(), 'auth_error');
            return false;
        }
    }
    
    /**
     * بررسی دسترسی نقش
     */
    public static function requireRole($requiredRole)
    {
        if (!self::isLoggedIn()) {
            self::redirectToLogin();
            return false;
        }
        
        $currentRole = self::getCurrentRole();
        
        // ادمین به همه چیز دسترسی دارد
        if ($currentRole === 'admin') {
            return true;
        }
        
        // بررسی نقش مورد نیاز
        if ($currentRole !== $requiredRole) {
            self::accessDenied();
            return false;
        }
        
        return true;
    }
    
    /**
     * بررسی دسترسی ادمین
     */
    public static function requireAdmin()
    {
        return self::requireRole('admin');
    }
    
    /**
     * بررسی دسترسی منیجر
     */
    public static function requireManager()
    {
        return self::requireRole('manager');
    }
    
    /**
     * بررسی دسترسی اپراتور
     */
    public static function requireOperator()
    {
        return self::requireRole('operator');
    }
    
    /**
     * بررسی دسترسی ادمین یا منیجر
     */
    public static function requireAdminOrManager()
    {
        if (!self::isLoggedIn()) {
            self::redirectToLogin();
            return false;
        }
        
        $currentRole = self::getCurrentRole();
        
        if (!in_array($currentRole, ['admin', 'manager'])) {
            self::accessDenied();
            return false;
        }
        
        return true;
    }
    
    /**
     * هدایت به صفحه ورود
     */
    private static function redirectToLogin()
    {
        $securityService = self::getSecurityService();
        
        // ثبت تلاش دسترسی غیرمجاز
        $securityService->logSecurityEvent(
            'unauthorized_access_attempt',
            null,
            null,
            null,
            null,
            'medium',
            'تلاش دسترسی بدون احراز هویت'
        );
        
        // هدایت به صفحه ورود
        header('Location: login.php');
        exit;
    }
    
    /**
     * دسترسی رد شده
     */
    private static function accessDenied()
    {
        $securityService = self::getSecurityService();
        
        // ثبت تلاش دسترسی غیرمجاز
        $securityService->logSecurityEvent(
            'insufficient_permissions',
            'users',
            self::getCurrentUserId(),
            null,
            null,
            'medium',
            'تلاش دسترسی با نقش نامناسب: ' . self::getCurrentRole()
        );
        
        // نمایش صفحه خطا
        http_response_code(403);
        echo '<h1>دسترسی غیرمجاز</h1>';
        echo '<p>شما مجوز دسترسی به این بخش را ندارید.</p>';
        echo '<a href="dashboard.php">بازگشت به داشبورد</a>';
        exit;
    }
    
    /**
     * بررسی انقضای Session
     */
    public static function checkSessionTimeout()
    {
        if (!self::isLoggedIn()) {
            return false;
        }
        
        $timeout = 3600; // 1 ساعت
        $loginTime = $_SESSION['login_time'] ?? 0;
        
        if (time() - $loginTime > $timeout) {
            self::logout();
            return false;
        }
        
        return true;
    }
    
    /**
     * دریافت IP آدرس کلاینت
     */
    private static function getClientIP()
    {
        $ipKeys = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
        
        foreach ($ipKeys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    /**
     * بررسی CSRF Token
     */
    public static function validateCSRF($token)
    {
        $securityService = self::getSecurityService();
        
        if (!Utils::validateCSRFToken($token)) {
            $securityService->logSecurityEvent(
                'csrf_validation_failed',
                null,
                null,
                null,
                null,
                'medium',
                'تلاش دسترسی غیرمجاز - CSRF Token نامعتبر'
            );
            return false;
        }
        
        return true;
    }
    
    /**
     * دریافت اطلاعات کاربر
     */
    public static function getUserInfo($userId = null)
    {
        try {
            $db = Database::getInstance();
            $userId = $userId ?? self::getCurrentUserId();
            
            if (!$userId) {
                return null;
            }
            
            $db->query("
                SELECT id, username, name, first_name, last_name, 
                       phone, email, role, is_active, last_login
                FROM users 
                WHERE id = :userId
            ", ['userId' => $userId]);
            
            return $db->getOne();
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در دریافت اطلاعات کاربر: " . $e->getMessage(), 'auth_error');
            return null;
        }
    }
    
    /**
     * تغییر رمز عبور
     */
    public static function changePassword($currentPassword, $newPassword)
    {
        try {
            if (!self::isLoggedIn()) {
                return [
                    'success' => false,
                    'message' => 'ابتدا وارد شوید'
                ];
            }
            
            $db = Database::getInstance();
            $userId = self::getCurrentUserId();
            
            // دریافت رمز فعلی
            $db->query("SELECT password FROM users WHERE id = :userId", ['userId' => $userId]);
            $user = $db->getOne();
            
            if (!password_verify($currentPassword, $user['password'])) {
                return [
                    'success' => false,
                    'message' => 'رمز عبور فعلی اشتباه است'
                ];
            }
            
            // بررسی قوت رمز جدید
            if (strlen($newPassword) < 8) {
                return [
                    'success' => false,
                    'message' => 'رمز عبور باید حداقل 8 کاراکتر باشد'
                ];
            }
            
            // به‌روزرسانی رمز عبور
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            
            $db->query("
                UPDATE users 
                SET password = :password 
                WHERE id = :userId
            ", [
                'password' => $hashedPassword,
                'userId' => $userId
            ]);
            
            // ثبت تغییر رمز عبور
            $securityService = self::getSecurityService();
            $securityService->logSecurityEvent(
                'password_changed',
                'users',
                $userId,
                null,
                null,
                'medium',
                'تغییر رمز عبور کاربر'
            );
            
            return [
                'success' => true,
                'message' => 'رمز عبور با موفقیت تغییر کرد'
            ];
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در تغییر رمز عبور: " . $e->getMessage(), 'auth_error');
            return [
                'success' => false,
                'message' => 'خطا در تغییر رمز عبور'
            ];
        }
    }
}

<?php
/**
 * کلاس سرویس امنیتی
 * فاز ۶: Audit و Security
 */
require_once dirname(dirname(__DIR__)) . '/config.php';

class SecurityService
{
    private $db;
    private $settings;
    
    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->loadSecuritySettings();
    }
    
    /**
     * بارگذاری تنظیمات امنیتی
     */
    private function loadSecuritySettings()
    {
        $this->settings = [];
        try {
            $this->db->query("SELECT setting_key, setting_value FROM security_settings WHERE is_active = 1");
            foreach ($this->db->getAll() as $row) {
                $this->settings[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Exception $e) {
            Utils::logSystem("خطا در بارگذاری تنظیمات امنیتی: " . $e->getMessage(), 'security_error');
        }
    }
    
    /**
     * ثبت لاگ ورود کاربر
     */
    public function logUserLogin($userId, $username, $ipAddress, $userAgent, $status, $failureReason = null)
    {
        try {
            $this->db->query("
                INSERT INTO user_login_logs (
                    user_id, username, ip_address, user_agent, 
                    login_status, failure_reason, login_at
                ) VALUES (
                    :userId, :username, :ipAddress, :userAgent,
                    :status, :failureReason, NOW()
                )
            ", [
                'userId' => $userId,
                'username' => $username,
                'ipAddress' => $ipAddress,
                'userAgent' => $userAgent,
                'status' => $status,
                'failureReason' => $failureReason
            ]);
            
            // بررسی تلاش ورود ناموفق - غیرفعال شده
            // if ($status === 'failed') {
            //     $this->checkFailedLogins($ipAddress);
            // }
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در ثبت لاگ ورود: " . $e->getMessage(), 'security_error');
        }
    }
    
    /**
     * ثبت لاگ امنیتی
     */
    public function logSecurityEvent($action, $targetTable = null, $targetId = null, $oldValues = null, $newValues = null, $riskLevel = 'low', $description = '')
    {
        try {
            $userId = $_SESSION['user_id'] ?? null;
            $ipAddress = $this->getClientIP();
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            
            $this->db->query("
                INSERT INTO security_logs (
                    user_id, action, target_table, target_id,
                    old_values, new_values, ip_address, user_agent,
                    risk_level, description, created_at
                ) VALUES (
                    :userId, :action, :targetTable, :targetId,
                    :oldValues, :newValues, :ipAddress, :userAgent,
                    :riskLevel, :description, NOW()
                )
            ", [
                'userId' => $userId,
                'action' => $action,
                'targetTable' => $targetTable,
                'targetId' => $targetId,
                'oldValues' => $oldValues ? json_encode($oldValues) : null,
                'newValues' => $newValues ? json_encode($newValues) : null,
                'ipAddress' => $ipAddress,
                'userAgent' => $userAgent,
                'riskLevel' => $riskLevel,
                'description' => $description
            ]);
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در ثبت لاگ امنیتی: " . $e->getMessage(), 'security_error');
        }
    }
    
    /**
     * بررسی تلاش ورود ناموفق
     */
    private function checkFailedLogins($ipAddress)
    {
        // محدودیت تلاش‌های ورود غیرفعال شده - توسط کاربر درخواست شده
        return;
        
        try {
            $threshold = (int)($this->settings['failed_login_threshold'] ?? 10);
            
            $this->db->query("
                SELECT COUNT(*) as failed_count
                FROM user_login_logs
                WHERE ip_address = :ipAddress 
                AND login_status = 'failed'
                AND login_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
            ", ['ipAddress' => $ipAddress]);
            
            $result = $this->db->getOne();
            $failedCount = $result['failed_count'] ?? 0;
            
            if ($failedCount >= $threshold) {
                $this->logSecurityEvent(
                    'suspicious_login_attempts',
                    null,
                    null,
                    null,
                    null,
                    'high',
                    "تعداد تلاش ورود ناموفق: {$failedCount} از IP: {$ipAddress}"
                );
            }
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در بررسی تلاش ورود ناموفق: " . $e->getMessage(), 'security_error');
        }
    }
    
    /**
     * دریافت IP آدرس کلاینت
     */
    private function getClientIP()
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
     * بررسی امنیت CSRF
     */
    public function validateCSRF($token)
    {
        if (!Utils::validateCSRFToken($token)) {
            $this->logSecurityEvent(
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
     * بررسی دسترسی کاربر
     */
    public function checkUserAccess($requiredRole, $userId = null)
    {
        $userId = $userId ?? ($_SESSION['user_id'] ?? null);
        
        if (!$userId) {
            $this->logSecurityEvent(
                'unauthorized_access_attempt',
                null,
                null,
                null,
                null,
                'high',
                'تلاش دسترسی بدون احراز هویت'
            );
            return false;
        }
        
        try {
            $this->db->query("
                SELECT role, is_active FROM users 
                WHERE id = :userId
            ", ['userId' => $userId]);
            
            $user = $this->db->getOne();
            
            if (!$user || !$user['is_active']) {
                $this->logSecurityEvent(
                    'inactive_user_access',
                    'users',
                    $userId,
                    null,
                    null,
                    'medium',
                    'تلاش دسترسی کاربر غیرفعال'
                );
                return false;
            }
            
            if ($user['role'] !== $requiredRole && $user['role'] !== 'admin') {
                $this->logSecurityEvent(
                    'insufficient_permissions',
                    'users',
                    $userId,
                    null,
                    null,
                    'medium',
                    "تلاش دسترسی با نقش نامناسب: {$user['role']} (مورد نیاز: {$requiredRole})"
                );
                return false;
            }
            
            return true;
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در بررسی دسترسی کاربر: " . $e->getMessage(), 'security_error');
            return false;
        }
    }
    
    /**
     * دریافت گزارش امنیتی
     */
    public function getSecurityReport($dateFrom = null, $dateTo = null)
    {
        try {
            $whereConditions = [];
            $params = [];
            
            if ($dateFrom) {
                $whereConditions[] = "created_at >= :dateFrom";
                $params['dateFrom'] = $dateFrom . ' 00:00:00';
            }
            
            if ($dateTo) {
                $whereConditions[] = "created_at <= :dateTo";
                $params['dateTo'] = $dateTo . ' 23:59:59';
            }
            
            $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
            
            $this->db->query("
                SELECT 
                    DATE(created_at) as log_date,
                    COUNT(*) as total_events,
                    COUNT(CASE WHEN risk_level = 'low' THEN 1 END) as low_risk,
                    COUNT(CASE WHEN risk_level = 'medium' THEN 1 END) as medium_risk,
                    COUNT(CASE WHEN risk_level = 'high' THEN 1 END) as high_risk,
                    COUNT(CASE WHEN risk_level = 'critical' THEN 1 END) as critical_risk,
                    COUNT(DISTINCT user_id) as unique_users,
                    COUNT(DISTINCT ip_address) as unique_ips
                FROM security_logs
                {$whereClause}
                GROUP BY DATE(created_at)
                ORDER BY log_date DESC
                LIMIT 30
            ", $params);
            
            return $this->db->getAll();
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در دریافت گزارش امنیتی: " . $e->getMessage(), 'security_error');
            return [];
        }
    }
    
    /**
     * دریافت گزارش ورود کاربران
     */
    public function getUserLoginReport($userId = null)
    {
        try {
            $whereClause = $userId ? 'WHERE user_id = :userId' : '';
            $params = $userId ? ['userId' => $userId] : [];
            
            $this->db->query("
                SELECT * FROM user_login_summary
                {$whereClause}
                ORDER BY last_login DESC
            ", $params);
            
            return $this->db->getAll();
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در دریافت گزارش ورود کاربران: " . $e->getMessage(), 'security_error');
            return [];
        }
    }
    
    /**
     * پاکسازی لاگ‌های قدیمی
     */
    public function cleanupOldLogs()
    {
        try {
            $retentionDays = (int)($this->settings['audit_log_retention_days'] ?? 365);
            
            // پاکسازی لاگ‌های ورود
            $this->db->query("
                DELETE FROM user_login_logs 
                WHERE login_at < DATE_SUB(NOW(), INTERVAL :retentionDays DAY)
            ", ['retentionDays' => $retentionDays]);
            
            // پاکسازی لاگ‌های امنیتی
            $this->db->query("
                DELETE FROM security_logs 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL :retentionDays DAY)
            ", ['retentionDays' => $retentionDays]);
            
            // پاکسازی لاگ‌های پورسانت
            $this->db->query("
                DELETE FROM commission_logs 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL :retentionDays DAY)
            ", ['retentionDays' => $retentionDays]);
            
            Utils::logSystem("پاکسازی لاگ‌های قدیمی انجام شد - {$retentionDays} روز", 'security');
            
            return true;
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در پاکسازی لاگ‌های قدیمی: " . $e->getMessage(), 'security_error');
            return false;
        }
    }
    
    /**
     * دریافت آمار کلی سیستم
     */
    public function getSystemOverview()
    {
        try {
            $this->db->query("SELECT * FROM system_overview ORDER BY table_name");
            return $this->db->getAll();
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در دریافت آمار کلی سیستم: " . $e->getMessage(), 'security_error');
            return [];
        }
    }
}

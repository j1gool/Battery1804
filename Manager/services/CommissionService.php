<?php
/**
 * کلاس سرویس مدیریت پورسانت‌ها
 * سیستم مدیریت مشتری - باطری سیار 1804
 * 
 * این کلاس تمام عملیات مربوط به محاسبه، ایجاد، به‌روزرسانی و گزارش‌گیری پورسانت‌ها را مدیریت می‌کند.
 * شامل محاسبه خودکار پورسانت معرف (3%) و منیجر (2%) بر اساس مبلغ فروش.
 * 
 * @author سیستم مدیریت مشتری
 * @version 1.0.0
 * @since 2024-01-01
 * @package Manager\Services
 */

require_once dirname(dirname(__DIR__)) . '/config.php';

class CommissionService
{
    private $db;
    private $settings;
    
    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->loadSettings();
    }
    
    /**
     * بارگذاری تنظیمات پورسانت
     */
    private function loadSettings()
    {
        $this->settings = [];
        try {
            $this->db->query("SELECT setting_key, setting_value FROM commission_settings WHERE is_active = 1");
            foreach ($this->db->getAll() as $row) {
                $this->settings[$row['setting_key']] = (float)$row['setting_value'];
            }
        } catch (Exception $e) {
            Utils::logSystem("خطا در بارگذاری تنظیمات پورسانت: " . $e->getMessage(), 'commission_error');
        }
    }
    
    /**
     * بررسی فعال بودن سیستم پورسانت
     */
    public function isCommissionSystemActive()
    {
        return isset($this->settings['system_active']) && $this->settings['system_active'] == 1;
    }
    
    /**
     * دریافت درصد پورسانت معرف
     */
    public function getReferrerPercentage()
    {
        return $this->settings['referrer_percentage'] ?? 3.00;
    }
    
    /**
     * دریافت درصد پورسانت منیجر
     */
    public function getManagerPercentage()
    {
        return $this->settings['manager_percentage'] ?? 2.00;
    }
    
    /**
     * محاسبه پورسانت بر اساس مبلغ و نوع
     */
    public function calculateCommission($amount, $type = 'referrer')
    {
        if (!$this->isCommissionSystemActive()) {
            return 0;
        }
        
        $percentage = ($type === 'referrer') ? $this->getReferrerPercentage() : $this->getManagerPercentage();
        $commission = ($amount * $percentage) / 100;
        
        // اعمال حداقل و حداکثر مبلغ
        $minAmount = $this->settings['min_commission_amount'] ?? 0;
        $maxAmount = $this->settings['max_commission_amount'] ?? PHP_FLOAT_MAX;
        
        if ($commission < $minAmount) {
            $commission = 0;
        } elseif ($commission > $maxAmount) {
            $commission = $maxAmount;
        }
        
        return round($commission, 2);
    }
    
    /**
     * ایجاد پورسانت برای یک فروش
     * متد اصلی فاز ۱
     */
    public function createCommission($saleId, $referrerId, $managerId, $saleAmount)
    {
        try {
            // بررسی فعال بودن سیستم
            if (!$this->isCommissionSystemActive()) {
                return [
                    'success' => false,
                    'message' => 'سیستم پورسانت غیرفعال است'
                ];
            }
            
            // اعتبارسنجی ورودی‌ها
            if (empty($saleId) || empty($referrerId) || empty($managerId) || $saleAmount <= 0) {
                return [
                    'success' => false,
                    'message' => 'اطلاعات ورودی ناقص یا نامعتبر است'
                ];
            }
            
            // بررسی وجود فروش
            $this->db->query("SELECT id, net_amount FROM sales WHERE id = :saleId", ['saleId' => $saleId]);
            $sale = $this->db->getOne();
            
            if (!$sale) {
                return [
                    'success' => false,
                    'message' => 'فروش یافت نشد'
                ];
            }
            
            // بررسی وجود معرف
            $this->db->query("SELECT id, manager_id FROM referrers WHERE id = :referrerId AND is_active = 1", ['referrerId' => $referrerId]);
            $referrer = $this->db->getOne();
            
            if (!$referrer) {
                return [
                    'success' => false,
                    'message' => 'معرف یافت نشد یا غیرفعال است'
                ];
            }
            
            // بررسی وجود منیجر
            $this->db->query("SELECT id FROM users WHERE id = :managerId AND role = 'manager' AND is_active = 1", ['managerId' => $managerId]);
            $manager = $this->db->getOne();
            
            if (!$manager) {
                return [
                    'success' => false,
                    'message' => 'منیجر یافت نشد یا غیرفعال است'
                ];
            }
            
            // بررسی عدم وجود پورسانت قبلی
            $this->db->query("SELECT id FROM commissions WHERE sale_id = :saleId", ['saleId' => $saleId]);
            if ($this->db->rowCount() > 0) {
                return [
                    'success' => false,
                    'message' => 'پورسانت برای این فروش قبلاً محاسبه شده است'
                ];
            }
            
            // محاسبه پورسانت‌ها
            $referrerCommission = $this->calculateCommission($saleAmount, 'referrer');
            $managerCommission = $this->calculateCommission($saleAmount, 'manager');
            
            // شروع تراکنش
            $this->db->beginTransaction();
            
            try {
                // ثبت پورسانت
                $this->db->query("
                    INSERT INTO commissions (
                        sale_id, referrer_id, manager_id, sale_amount,
                        referrer_percentage, manager_percentage,
                        referrer_commission, manager_commission,
                        referrer_status, manager_status,
                        created_at
                    ) VALUES (
                        :saleId, :referrerId, :managerId, :saleAmount,
                        :referrerPercentage, :managerPercentage,
                        :referrerCommission, :managerCommission,
                        'pending', 'pending',
                        NOW()
                    )
                ", [
                    'saleId' => $saleId,
                    'referrerId' => $referrerId,
                    'managerId' => $managerId,
                    'saleAmount' => $saleAmount,
                    'referrerPercentage' => $this->getReferrerPercentage(),
                    'managerPercentage' => $this->getManagerPercentage(),
                    'referrerCommission' => $referrerCommission,
                    'managerCommission' => $managerCommission
                ]);
                
                $commissionId = $this->db->lastInsertId();
                
                // به‌روزرسانی وضعیت فروش
                $this->db->query("
                    UPDATE sales 
                    SET is_commission_calculated = 1, commission_calculated_at = NOW() 
                    WHERE id = :saleId
                ", ['saleId' => $saleId]);
                
                // ثبت لاگ
                $this->logCommissionAction($commissionId, 'created', null, 'pending', $referrerCommission + $managerCommission, 'پورسانت جدید ایجاد شد');
                
                // تأیید تراکنش
                $this->db->commit();
                
                Utils::logSystem("پورسانت جدید ایجاد شد - ID: {$commissionId}, فروش: {$saleId}, معرف: {$referrerId}, منیجر: {$managerId}", 'commission');
                
                return [
                    'success' => true,
                    'commission_id' => $commissionId,
                    'referrer_commission' => $referrerCommission,
                    'manager_commission' => $managerCommission,
                    'message' => 'پورسانت با موفقیت ایجاد شد'
                ];
                
            } catch (Exception $e) {
                $this->db->rollback();
                throw $e;
            }
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در ایجاد پورسانت: " . $e->getMessage(), 'commission_error');
            return [
                'success' => false,
                'message' => 'خطا در ایجاد پورسانت: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * به‌روزرسانی وضعیت پورسانت
     */
    public function updateCommissionStatus($commissionId, $type, $newStatus, $userId = null)
    {
        try {
            // بررسی وجود پورسانت
            $this->db->query("SELECT * FROM commissions WHERE id = :commissionId", ['commissionId' => $commissionId]);
            $commission = $this->db->getOne();
            
            if (!$commission) {
                return [
                    'success' => false,
                    'message' => 'پورسانت یافت نشد'
                ];
            }
            
            $oldStatus = $commission[$type . '_status'];
            
            if ($oldStatus === $newStatus) {
                return [
                    'success' => false,
                    'message' => 'وضعیت قبلاً تغییر کرده است'
                ];
            }
            
            // به‌روزرسانی وضعیت
            $updateField = $type . '_status';
            $paidAtField = $type . '_paid_at';
            
            $query = "UPDATE commissions SET {$updateField} = :newStatus";
            $params = ['commissionId' => $commissionId, 'newStatus' => $newStatus];
            
            if ($newStatus === 'paid') {
                $query .= ", {$paidAtField} = NOW()";
            } elseif ($newStatus === 'pending') {
                $query .= ", {$paidAtField} = NULL";
            }
            
            $query .= " WHERE id = :commissionId";
            
            $this->db->query($query, $params);
            
            // ثبت لاگ
            $this->logCommissionAction($commissionId, 'status_changed', $oldStatus, $newStatus, null, "وضعیت {$type} از {$oldStatus} به {$newStatus} تغییر کرد", $userId);
            
            Utils::logSystem("وضعیت پورسانت تغییر کرد - ID: {$commissionId}, نوع: {$type}, از: {$oldStatus}, به: {$newStatus}", 'commission');
            
            return [
                'success' => true,
                'message' => 'وضعیت پورسانت با موفقیت به‌روزرسانی شد'
            ];
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در به‌روزرسانی وضعیت پورسانت: " . $e->getMessage(), 'commission_error');
            return [
                'success' => false,
                'message' => 'خطا در به‌روزرسانی وضعیت: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * دریافت خلاصه پورسانت منیجر
     */
    public function getManagerCommissionSummary($managerId = null)
    {
        try {
            $whereClause = $managerId ? "WHERE manager_id = :managerId" : "";
            $params = $managerId ? ['managerId' => $managerId] : [];
            
            $this->db->query("
                SELECT * FROM manager_commission_summary 
                {$whereClause}
                ORDER BY total_manager_commission DESC
            ", $params);
            
            return $this->db->getAll();
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در دریافت خلاصه پورسانت منیجر: " . $e->getMessage(), 'commission_error');
            return [];
        }
    }
    
    /**
     * دریافت خلاصه پورسانت معرف
     */
    public function getReferrerCommissionSummary($referrerId = null)
    {
        try {
            $whereClause = $referrerId ? "WHERE referrer_id = :referrerId" : "";
            $params = $referrerId ? ['referrerId' => $referrerId] : [];
            
            $this->db->query("
                SELECT * FROM referrer_summary 
                {$whereClause}
                ORDER BY total_commission DESC
            ", $params);
            
            return $this->db->getAll();
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در دریافت خلاصه پورسانت معرف: " . $e->getMessage(), 'commission_error');
            return [];
        }
    }
    
    /**
     * ثبت لاگ عملیات پورسانت
     */
    private function logCommissionAction($commissionId, $action, $oldStatus = null, $newStatus = null, $amount = null, $description = '', $createdBy = null)
    {
        try {
            $this->db->query("
                INSERT INTO commission_logs (
                    commission_id, action, old_status, new_status, 
                    amount, description, created_by, created_at
                ) VALUES (
                    :commissionId, :action, :oldStatus, :newStatus,
                    :amount, :description, :createdBy, NOW()
                )
            ", [
                'commissionId' => $commissionId,
                'action' => $action,
                'oldStatus' => $oldStatus,
                'newStatus' => $newStatus,
                'amount' => $amount,
                'description' => $description,
                'createdBy' => $createdBy
            ]);
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در ثبت لاگ پورسانت: " . $e->getMessage(), 'commission_error');
        }
    }
    
    /**
     * دریافت لیست پورسانت‌های در انتظار پرداخت
     */
    public function getPendingCommissions($type = 'both', $limit = 50)
    {
        try {
            $whereClause = '';
            if ($type === 'referrer') {
                $whereClause = "WHERE referrer_status = 'pending'";
            } elseif ($type === 'manager') {
                $whereClause = "WHERE manager_status = 'pending'";
            } else {
                $whereClause = "WHERE referrer_status = 'pending' OR manager_status = 'pending'";
            }
            
            $this->db->query("
                SELECT c.*, s.invoice_number, s.sale_date,
                       r.name as referrer_name, r.phone as referrer_phone,
                       u.name as manager_name
                FROM commissions c
                JOIN sales s ON s.id = c.sale_id
                JOIN referrers r ON r.id = c.referrer_id
                JOIN users u ON u.id = c.manager_id
                {$whereClause}
                ORDER BY c.created_at DESC
                LIMIT :limit
            ", ['limit' => $limit]);
            
            return $this->db->getAll();
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در دریافت پورسانت‌های در انتظار: " . $e->getMessage(), 'commission_error');
            return [];
        }
    }
    
    /**
     * دریافت آمار کلی پورسانت‌ها
     */
    public function getCommissionStats()
    {
        try {
            $this->db->query("
                SELECT 
                    COUNT(*) as total_commissions,
                    SUM(referrer_commission) as total_referrer_commission,
                    SUM(manager_commission) as total_manager_commission,
                    SUM(CASE WHEN referrer_status = 'paid' THEN referrer_commission ELSE 0 END) as paid_referrer_commission,
                    SUM(CASE WHEN manager_status = 'paid' THEN manager_commission ELSE 0 END) as paid_manager_commission,
                    SUM(CASE WHEN referrer_status = 'pending' THEN referrer_commission ELSE 0 END) as pending_referrer_commission,
                    SUM(CASE WHEN manager_status = 'pending' THEN manager_commission ELSE 0 END) as pending_manager_commission
                FROM commissions
            ");
            
            return $this->db->getOne();
            
        } catch (Exception $e) {
            Utils::logSystem("خطا در دریافت آمار پورسانت: " . $e->getMessage(), 'commission_error');
            return [];
        }
    }
}
<?php
/**
 * دریافت لیست منیجرها برای نمایش در تب لیست
 * Updated: 2024-01-15 - جدول فشرده
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/includes/jalali_date.php';

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'html' => ''];
$searchTerm = '';

try {
    $db = Database::getInstance();
    
    // بررسی اگر برای انتخاب معرف درخواست شده
    $forReferrer = isset($_GET['for_referrer']) && $_GET['for_referrer'] == '1';
    
    if ($forReferrer) {
        // لیست ادمین‌ها و منیجرها برای انتخاب
        $db->query("
            SELECT id, name, phone, role
            FROM users 
            WHERE role IN ('admin', 'manager')
            ORDER BY role ASC, name ASC
        ");
        
        $managers = $db->getAll();
        
        echo json_encode([
            'success' => true,
            'managers' => $managers
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // دریافت مقدار جستجو
    if (isset($_GET['search'])) {
        $searchTerm = trim($_GET['search']);
        if (function_exists('mb_substr')) {
            $searchTerm = mb_substr($searchTerm, 0, 80);
        } else {
            $searchTerm = substr($searchTerm, 0, 80);
        }
    }
    
    // دریافت لیست منیجرها به همراه تعداد معرف‌ها و مجموع فروش (با درنظرگیری تخفیف + فروش مستقیم)
    $params = [];
    $conditions = ["u.role IN ('manager', 'operator')"];
    
    if ($searchTerm !== '') {
        $params['search_name'] = '%' . $searchTerm . '%';
        $params['search_phone'] = '%' . $searchTerm . '%';
        $params['search_code'] = '%' . $searchTerm . '%';
        $conditions[] = "(u.name LIKE :search_name OR u.phone LIKE :search_phone OR u.referral_code LIKE :search_code)";
    }
    
    $whereSql = implode(' AND ', $conditions);
    
    $db->query("
        SELECT 
            u.id, u.username, u.name, u.phone, u.referral_code, u.created_at, u.role,
            COALESCE(COUNT(DISTINCT r.id), 0) AS total_referrers,
            COALESCE(SUM(c.total_amount - COALESCE(c.discount_amount, 0)), 0) + 
            COALESCE(SUM(cm.sale_amount), 0) AS total_sales,
            COALESCE(COUNT(DISTINCT cm.customer_id), 0) AS direct_sales_count,
            COALESCE(SUM(cm.sale_amount), 0) AS direct_sales_amount
        FROM users u
        LEFT JOIN referrers r ON r.manager_id = u.id
        LEFT JOIN customers c ON c.referrer_id = r.id
        LEFT JOIN commissions cm ON cm.manager_id = u.id AND cm.referrer_id IS NULL
        WHERE {$whereSql}
        GROUP BY u.id, u.username, u.name, u.phone, u.referral_code, u.created_at, u.role
        ORDER BY u.created_at DESC
    ", $params);
    
    $managers = $db->getAll();
    
    // دریافت آمار کلی (شامل manager و operator)
    $db->query("
        SELECT 
            COUNT(*) as total_operators
        FROM users 
        WHERE role IN ('manager', 'operator')
    ");
    
    $stats = $db->getOne();
    
    // تولید HTML
    $html = '';
    
    // آمار کلی
    $html .= '<div class="stats-grid">';
    $html .= '<div class="stat-card">';
    $html .= '<div class="stat-number">' . $stats['total_operators'] . '</div>';
    $html .= '<div class="stat-label">کل منیجرها</div>';
    $html .= '</div>';
    $html .= '<div class="stat-card">';
    $html .= '<div class="stat-number">' . $stats['total_operators'] . '</div>';
    $html .= '<div class="stat-label">منیجرهای فعال</div>';
    $html .= '</div>';
    $html .= '<div class="stat-card">';
    $html .= '<div class="stat-number">0</div>';
    $html .= '<div class="stat-label">منیجرهای غیرفعال</div>';
    $html .= '</div>';
    $html .= '</div>';
    
    // لیست منیجرها
    if (empty($managers)) {
        $html .= '<div class="empty-state">';
        $html .= '<i class="fas fa-user-tie"></i>';
        if ($searchTerm !== '') {
            $html .= '<h3>منیجر یافت نشد</h3>';
            $html .= '<p>عبارت "' . htmlspecialchars($searchTerm) . '" با هیچ منیجری مطابقت نداشت.</p>';
        } else {
            $html .= '<h3>منیجر یافت نشد</h3>';
            $html .= '<p>هیچ منیجری برای نمایش موجود نیست.</p>';
        }
        // دکمه افزودن منیجر در نسخه صفحه اصلی وجود دارد؛ اینجا تکراری حذف شد
        $html .= '</div>';
    } else {
        $html .= '<div class="managers-list">';
        $html .= '<h2><i class="fas fa-list"></i> لیست منیجرها</h2>';
        
        // جدول فشرده
        $html .= '<div class="table-container">';
        $html .= '<table class="manager-table">';
        $html .= '<thead>';
        $html .= '<tr>';
        $html .= '<th>نام کامل</th>';
        $html .= '<th>شماره تماس</th>';
        $html .= '<th>کد معرف</th>';
        $html .= '<th>نقش کاربر</th>';
        $html .= '<th>تعداد معرف‌ها</th>';
        $html .= '<th>فروش معرف (ریال)</th>';
        $html .= '<th>فروش مستقیم (ریال)</th>';
        $html .= '<th>فروش کل (ریال)</th>';
        $html .= '<th>تاریخ عضویت</th>';
        $html .= '<th style="text-align:center">عملیات</th>';
        $html .= '</tr>';
        $html .= '</thead>';
        $html .= '<tbody>';
        
        foreach ($managers as $manager) {
            $html .= '<tr>';
            $html .= '<td>';
            $html .= '<div class="manager-name">';
            $html .= htmlspecialchars($manager['name']);
            $html .= '</div>';
            $html .= '</td>';
            $html .= '<td>';
            $html .= '<div class="manager-phone">';
            $html .= htmlspecialchars($manager['phone']);
            $html .= '</div>';
            $html .= '</td>';
            $html .= '<td>';
            $html .= '<div class="referral-code-display">';
            if (!empty($manager['referral_code'])) {
                $html .= '<code style="background: #e3f2fd; padding: 4px 8px; border-radius: 4px; color: #1976d2; font-weight: 600;">';
                $html .= htmlspecialchars($manager['referral_code']);
                $html .= '</code>';
            } else {
                $html .= '<span style="color: #999;">-</span>';
            }
            $html .= '</div>';
            $html .= '</td>';
            $html .= '<td>';
            $html .= '<span class="status-badge status-active">منیجر</span>';
            $html .= '</td>';
            
            // تعداد معرف‌ها
            $html .= '<td class="ref-count">';
            $html .= '<span class="referral-count">' . intval($manager['total_referrers']) . '</span>';
            $html .= '</td>';
            
            // فروش معرف (فروش از طریق معرف‌ها)
            $referrerSales = intval($manager['total_sales']) - intval($manager['direct_sales_amount']);
            $html .= '<td class="sales-amount">';
            $html .= '<span class="referrer-sales">' . number_format($referrerSales) . '</span>';
            $html .= '</td>';
            
            // فروش مستقیم
            $html .= '<td class="sales-amount">';
            if (intval($manager['direct_sales_count']) > 0) {
                $html .= '<span class="direct-sales" style="color: #ff9800; font-weight: bold;">' . number_format($manager['direct_sales_amount']) . '</span>';
                $html .= ' <small style="color: #666;">(' . intval($manager['direct_sales_count']) . ' فاکتور)</small>';
            } else {
                $html .= '<span style="color: #999;">-</span>';
            }
            $html .= '</td>';
            
            // فروش کل
            $html .= '<td class="sales-amount">';
            $html .= '<span class="total-sales" style="font-weight: bold; color: #4caf50;">' . number_format($manager['total_sales']) . '</span>';
            $html .= '</td>';
            
            $html .= '<td>';
            $html .= '<div class="manager-date">';
            $html .= gregorianToJalaliDateOnly($manager['created_at']);
            $html .= '</div>';
            $html .= '</td>';
            $html .= '<td class="actions">';
            $html .= '<button class="btn-edit edit-manager-btn" data-manager-id="' . $manager['id'] . '" title="ویرایش منیجر">';
            $html .= '<i class="fas fa-edit"></i>';
            $html .= '</button>';
            $html .= '<button class="btn-delete delete-manager-btn" data-manager-id="' . $manager['id'] . '" title="حذف منیجر">';
            $html .= '<i class="fas fa-trash"></i>';
            $html .= '</button>';
            $html .= '<button class="btn-view view-manager-stats-btn" data-manager-id="' . $manager['id'] . '" title="مشاهده آمار">';
            $html .= '<i class="fas fa-eye"></i>';
            $html .= '</button>';
            $html .= '</td>';
            $html .= '</tr>';
        }
        
        $html .= '</tbody>';
        $html .= '</table>';
        $html .= '</div>';
        $html .= '</div>';
    }
    
    $response['success'] = true;
    $response['html'] = $html;
    
} catch (Exception $e) {
    $response['html'] = '<div class="alert alert-danger">خطا در بارگذاری لیست منیجرها: ' . $e->getMessage() . '</div>';
}

echo json_encode($response);
?>
<?php
/**
 * دریافت تنظیمات کمیسیون - نسخه کارت‌های زیبا
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';

// شروع session اگر شروع نشده
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'html' => ''];

try {
    $db = Database::getInstance();
    
    // دریافت تنظیمات کمیسیون از جدول موجود
    $settings = [];
    try {
        $db->query("SELECT setting_key, setting_value, description FROM commission_settings WHERE is_active = 1");
        $results = $db->getAll();
        
        foreach ($results as $result) {
            $settings[$result['setting_key']] = [
                'value' => $result['setting_value'],
                'description' => $result['description']
            ];
        }
    } catch (Exception $e) {
        // تنظیمات پیش‌فرض
        $settings = [
            'referrer_percentage' => ['value' => '3.00', 'description' => 'درصد کمیسیون معرف'],
            'manager_percentage' => ['value' => '2.00', 'description' => 'درصد کمیسیون اپراتور'],
            'system_active' => ['value' => '1.00', 'description' => 'وضعیت فعال بودن سیستم']
        ];
    }
    
    // تولید HTML با کارت‌های زیبا
    $html = '<div class="commission-settings">';
    
    if (empty($settings)) {
        $html .= '<div class="empty-state">';
        $html .= '<i class="fas fa-cog"></i>';
        $html .= '<h3>تنظیمات کمیسیون یافت نشد</h3>';
        $html .= '<p>تنظیمات کمیسیون هنوز تعریف نشده است</p>';
        $html .= '</div>';
    } else {
        foreach ($settings as $key => $setting) {
            // تعیین آیکون بر اساس نوع تنظیم
            $icon = 'fas fa-cog';
            $valueDisplay = $setting['value'];
            
            switch ($key) {
                case 'referrer_percentage':
                    $icon = 'fas fa-percentage';
                    $valueDisplay = $setting['value'] . '%';
                    break;
                case 'manager_percentage':
                    $icon = 'fas fa-percentage';
                    $valueDisplay = $setting['value'] . '%';
                    break;
                case 'system_active':
                    $icon = 'fas fa-power-off';
                    $valueDisplay = ($setting['value'] == '1.00') ? 'فعال' : 'غیرفعال';
                    break;
            }
            
            $html .= '<div class="commission-card">';
            $html .= '<div class="card-header">';
            $html .= '<h3><i class="' . $icon . '"></i> ' . htmlspecialchars($setting['description']) . '</h3>';
            $html .= '<button class="edit-btn" onclick="openEditModal(\'' . $key . '\', \'' . $setting['value'] . '\')">';
            $html .= '<i class="fas fa-edit"></i> ویرایش';
            $html .= '</button>';
            $html .= '</div>';
            $html .= '<div class="card-body">';
            $html .= '<div class="value">' . htmlspecialchars($valueDisplay) . '</div>';
            $html .= '<div class="key">' . htmlspecialchars($key) . '</div>';
            $html .= '</div>';
            $html .= '</div>';
        }
    }
    
    $html .= '</div>';
    
    $response['success'] = true;
    $response['html'] = $html;
    
} catch (Exception $e) {
    $response['html'] = '<div class="alert alert-danger">خطا در بارگذاری تنظیمات: ' . $e->getMessage() . '</div>';
}

echo json_encode($response);
?>
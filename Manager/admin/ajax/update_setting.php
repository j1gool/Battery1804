<?php
/**
 * بروزرسانی تنظیمات کمیسیون
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php';

// شروع session اگر شروع نشده
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'message' => ''];

try {
    // بررسی دسترسی ادمین
    if (!isLoggedIn() || $_SESSION['role'] !== 'admin') {
        throw new Exception('دسترسی غیرمجاز');
    }
    
    // دریافت داده‌ها (از JSON یا POST)
    $input = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // اگر فرم POST باشد
        if (!empty($_POST['key']) && !empty($_POST['value'])) {
            $input = $_POST;
            // بررسی CSRF از POST
            $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
        } else {
            // سعی در خواندن JSON
            $jsonInput = json_decode(file_get_contents('php://input'), true);
            if ($jsonInput) {
                $input = $jsonInput;
                $csrfToken = $input['csrf_token'] ?? '';
            } else {
                throw new Exception('داده‌های نامعتبر');
            }
        }
    } else {
        throw new Exception('درخواست نامعتبر: متد باید POST باشد');
    }
    
    // بررسی CSRF
    if (!Utils::validateCSRFToken($csrfToken ?? '')) {
        throw new Exception('درخواست نامعتبر');
    }
    
    $settingKey = trim($input['key'] ?? '');
    $settingValue = trim($input['value'] ?? '');
    
    if (!$settingKey || !$settingValue) {
        throw new Exception('کلید و مقدار تنظیم الزامی است');
    }
    
    $db = Database::getInstance();
    
    // بررسی وجود تنظیم
    $db->query("SELECT id FROM commission_settings WHERE setting_key = :key", ['key' => $settingKey]);
    $existingSetting = $db->getOne();
    
    if ($existingSetting) {
        // بروزرسانی تنظیم موجود
        $db->query("
            UPDATE commission_settings 
            SET setting_value = :value, updated_at = NOW() 
            WHERE setting_key = :key
        ", [
            'value' => $settingValue,
            'key' => $settingKey
        ]);
    } else {
        // ایجاد تنظیم جدید
        $db->query("
            INSERT INTO commission_settings (setting_key, setting_value, description, is_active, created_at, updated_at) 
            VALUES (:key, :value, :description, 1, NOW(), NOW())
        ", [
            'key' => $settingKey,
            'value' => $settingValue,
            'description' => $settingKey
        ]);
    }
    
    $response['success'] = true;
    $response['message'] = 'تنظیمات با موفقیت بروزرسانی شد';
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>

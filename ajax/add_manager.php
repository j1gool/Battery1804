<?php
/**
 * افزودن منیجر جدید
 * سیستم مدیریت مشتری - باطری سیار 1804
 */
require_once dirname(__DIR__) . '/config.php';

// شروع session اگر شروع نشده
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once dirname(__DIR__) . '/Manager/services/SecurityService.php';
require_once dirname(__DIR__) . '/Manager/services/Auth.php';

// شروع session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'درخواست نامعتبر است.';
    echo json_encode($response);
    exit;
}

// بررسی CSRF token از هدر یا POST
$csrfToken = null;

// اول بررسی هدر X-CSRF-TOKEN
if (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'];
}
// اگر در هدر نبود، از POST بگیر
elseif (isset($_POST['csrf_token'])) {
    $csrfToken = $_POST['csrf_token'];
}

if (!$csrfToken || !Utils::validateCSRFToken($csrfToken)) {
    $response['message'] = 'خطای امنیتی. لطفا صفحه را رفرش کنید.';
    echo json_encode($response);
    exit;
}

// بررسی دسترسی ادمین
if (!Auth::isLoggedIn()) {
    $response['message'] = 'لطفا ابتدا وارد شوید.';
    echo json_encode($response);
    exit;
}

if (Auth::getCurrentRole() !== 'admin') {
    $response['message'] = 'دسترسی غیرمجاز.';
    echo json_encode($response);
    exit;
}

try {
    $db = Database::getInstance();
    $securityService = new SecurityService();
    
    // دریافت و اعتبارسنجی داده‌ها
    $name = Utils::sanitize($_POST['name'] ?? '');
    $phone = Utils::sanitize($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $referralCode = Utils::sanitize($_POST['referral_code'] ?? '');
    
    // اعتبارسنجی
    if (empty($name)) {
        $response['message'] = 'نام الزامی است.';
        echo json_encode($response);
        exit;
    }
    
    if (empty($phone)) {
        $response['message'] = 'شماره تماس الزامی است.';
        echo json_encode($response);
        exit;
    }
    
    if (!Utils::validatePhone($phone)) {
        $response['message'] = 'شماره تماس نامعتبر است.';
        echo json_encode($response);
        exit;
    }
    
    if (empty($password)) {
        $response['message'] = 'رمز عبور الزامی است.';
        echo json_encode($response);
        exit;
    }
    
    if (strlen($password) < 8) {
        $response['message'] = 'رمز عبور باید حداقل 8 کاراکتر باشد.';
        echo json_encode($response);
        exit;
    }
    
    if ($password !== $confirmPassword) {
        $response['message'] = 'رمز عبور و تأیید آن مطابقت ندارند.';
        echo json_encode($response);
        exit;
    }
    
    // بررسی تکراری بودن شماره تماس بر اساس ستون phone
    $db->query("SELECT id FROM users WHERE phone = :phone", ['phone' => $phone]);
    if ($db->rowCount() > 0) {
        $response['message'] = 'شماره تماس قبلاً ثبت شده است.';
        echo json_encode($response);
        exit;
    }
    
    // نام کاربری = شماره تماس
    $username = $phone;
    
    // اگر کد معرف خالی باشد، از شماره تماس استفاده کن
    if (empty($referralCode)) {
        $referralCode = $phone;
    }
    
    // بررسی تکراری نبودن کد معرف در جدول users
    $db->query("SELECT id FROM users WHERE referral_code = :code AND phone != :phone", [
        'code' => $referralCode,
        'phone' => $phone
    ]);
    if ($db->rowCount() > 0) {
        $response['message'] = 'این کد معرف قبلاً توسط منیجر یا اپراتور دیگری استفاده شده است. لطفاً کد دیگری انتخاب کنید.';
        echo json_encode($response);
        exit;
    }
    
    // بررسی تکراری نبودن کد معرف در جدول referrers
    $db->query("SELECT id FROM referrers WHERE referral_code = :code", [
        'code' => $referralCode
    ]);
    if ($db->rowCount() > 0) {
        $response['message'] = 'این کد معرف قبلاً توسط یک معرف استفاده شده است. لطفاً کد دیگری انتخاب کنید.';
        echo json_encode($response);
        exit;
    }
    
    // شروع تراکنش
    $db->beginTransaction();
    
    try {
        // ایجاد منیجر جدید
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        $db->query("INSERT INTO users (
                username, password, name, phone, role, is_active, referral_code
            ) VALUES (
                :username, :password, :name, :phone, 'manager', 1, :referralCode
            )",
            [
                'username' => $username,
                'password' => $hashedPassword,
                'name' => $name,
                'phone' => $phone,
                'referralCode' => $referralCode
            ]
        );
        
        $managerId = $db->lastInsertId();
        
        // ایجاد کیف پول اولیه برای منیجر تا در گزارش/تسویه قابل مشاهده باشد
        $db->query("
            INSERT INTO user_wallets (
                user_id, user_name, user_role, balance, pending_sales_count, lifetime_sales_count, notified_count_milestone, created_at, updated_at
            ) VALUES (
                :user_id, :user_name, 'manager', 0, 0, 0, 0, NOW(), NOW()
            )
            ON DUPLICATE KEY UPDATE 
                user_name = VALUES(user_name),
                user_role = VALUES(user_role),
                updated_at = VALUES(updated_at)
        ", [
            'user_id' => $managerId,
            'user_name' => $name,
        ]);
        
        // ثبت لاگ امنیتی
        $securityService->logSecurityEvent(
            'manager_added',
            'users',
            $managerId,
            null,
            [
                'name' => $name,
                'phone' => $phone,
                'role' => 'manager'
            ],
            'medium',
            "منیجر جدید اضافه شد: {$name} ({$phone})"
        );
        
        // تأیید تراکنش
        $db->commit();
        
        // لاگ‌گیری موفقیت
        Utils::logSystem("منیجر جدید اضافه شد - ID: {$managerId}, نام: {$name}", 'user_management');
        
        $response['success'] = true;
        $response['message'] = 'منیجر با موفقیت اضافه شد.';
        $response['manager_id'] = $managerId;
        $response['manager_name'] = $name;
        $response['manager_phone'] = $phone;
        
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
    
} catch (Exception $e) {
    $response['message'] = 'خطا در افزودن منیجر: ' . $e->getMessage();
    Utils::logSystem("خطا در افزودن منیجر: " . $e->getMessage(), 'user_management_error');
}

echo json_encode($response);
?>

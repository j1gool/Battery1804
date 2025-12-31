<?php
/**
 * بروزرسانی اپراتور
 */

// جلوگیری از نمایش خطاها
if (function_exists('ini_set')) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

// تنظیم header قبل از هر چیز
header('Content-Type: application/json; charset=utf-8');

// بافر خروجی
if (!ob_get_level()) {
    ob_start();
}

$response = ['success' => false, 'message' => ''];

// هندلر برای خطاهای fatal
register_shutdown_function(function() use (&$response) {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        while (ob_get_level() > 0) { ob_end_clean(); }
        $response['message'] = 'خطا در سیستم. لطفا دوباره تلاش کنید.';
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
    }
});

try {
    require_once dirname(__DIR__) . '/config.php';
    
    // شروع session اگر شروع نشده
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    require_once dirname(__DIR__) . '/Manager/services/SecurityService.php';
    require_once dirname(__DIR__) . '/Manager/services/Auth.php';
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $response['message'] = 'درخواست نامعتبر است.';
        $buffer = ob_get_clean();
        if (!empty($buffer)) { Utils::logSystem('edit_manager stray output: ' . trim($buffer), 'error'); }
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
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
        throw new Exception('خطای امنیتی. لطفا صفحه را رفرش کنید.');
    }
    
    // بررسی دسترسی ادمین
    if (!Auth::isLoggedIn()) {
        throw new Exception('لطفا ابتدا وارد شوید.');
    }
    
    if (Auth::getCurrentRole() !== 'admin') {
        throw new Exception('دسترسی غیرمجاز.');
    }
    
    $managerId = intval($_POST['manager_id'] ?? 0);
    $name = Utils::sanitize(trim($_POST['name'] ?? ''));
    $phone = Utils::sanitize(trim($_POST['phone'] ?? ''));
    $password = trim($_POST['password'] ?? '');
    $role = trim($_POST['role'] ?? 'operator');
    // کد معرف را sanitize نکنیم چون ممکن است عددی باشد و htmlspecialchars مشکل ایجاد کند
    $referralCode = trim($_POST['referral_code'] ?? '');
    
    // اعتبارسنجی
    if (!$managerId) {
        throw new Exception('شناسه اپراتور نامعتبر است');
    }
    
    if (empty($name)) {
        throw new Exception('نام الزامی است');
    }
    
    if (empty($phone)) {
        throw new Exception('شماره تماس الزامی است');
    }
    
    // اعتبارسنجی شماره تماس
    if (!Utils::validatePhone($phone)) {
        throw new Exception('شماره تماس نامعتبر است. شماره باید با 09 شروع شده و 11 رقم باشد');
    }
    
    // اعتبارسنجی رمز عبور (اگر وارد شده)
    if (!empty($password) && strlen($password) < 8) {
        throw new Exception('رمز عبور باید حداقل 8 کاراکتر باشد');
    }
    
    $db = Database::getInstance();
    
    // بررسی وجود اپراتور
    $db->query("SELECT id, name, phone, username, referral_code FROM users WHERE id = :id AND role IN ('manager', 'operator')", ['id' => $managerId]);
    $existingManager = $db->getOne();
    if (!$existingManager) {
        throw new Exception('اپراتور یافت نشد');
    }
    
    // بررسی تکراری بودن شماره تماس (ستون phone) - فقط اگر تغییر کرده باشد
    if ($phone !== $existingManager['phone']) {
        $db->query("SELECT id FROM users WHERE phone = :phone AND id != :id", ['phone' => $phone, 'id' => $managerId]);
        if ($db->rowCount() > 0) {
            throw new Exception('شماره تماس قبلاً توسط اپراتور دیگری استفاده شده است');
        }
    }
    
    // نام کاربری = شماره تماس
    $username = $phone;
    
    // بررسی تکراری بودن username - فقط اگر تغییر کرده باشد
    if ($username !== $existingManager['username']) {
        $db->query("SELECT id FROM users WHERE username = :username AND id != :id", ['username' => $username, 'id' => $managerId]);
        if ($db->rowCount() > 0) {
            throw new Exception('این شماره تماس قبلاً به عنوان نام کاربری استفاده شده است');
        }
    }
    
    // تبدیل کد معرف به string و normalize کردن
    $referralCode = trim((string)$referralCode);
    // اگر کد معرف خالی باشد، از شماره تماس استفاده کن
    if (empty($referralCode)) {
        $referralCode = $phone;
    }
    
    // بررسی تکراری نبودن کد معرف - فقط اگر تغییر کرده باشد
    $existingReferralCode = trim((string)($existingManager['referral_code'] ?? ''));
    if ($existingReferralCode === '') {
        $existingReferralCode = $existingManager['phone'] ?? ''; // اگر NULL یا خالی بود، از phone استفاده کن
    }
    
    // مقایسه با == به جای !== برای مقایسه loose (برای اطمینان از تطابق حتی با type mismatch)
    // همچنین بررسی می‌کنیم که آیا واقعاً تغییر کرده یا نه
    $hasChanged = ($referralCode != $existingReferralCode);
    
    if ($hasChanged) {
        // بررسی تکراری بودن کد معرف در جدول users (NULL را هم در نظر بگیر)
        $db->query("SELECT id FROM users WHERE referral_code = :code AND id != :id AND referral_code IS NOT NULL", [
            'code' => $referralCode,
            'id' => $managerId
        ]);
        if ($db->rowCount() > 0) {
            throw new Exception('این کد معرف قبلاً توسط منیجر یا اپراتور دیگری استفاده شده است. لطفاً کد دیگری انتخاب کنید');
        }
        
        // بررسی تکراری بودن کد معرف در جدول referrers
        $db->query("SELECT id FROM referrers WHERE referral_code = :code", [
            'code' => $referralCode
        ]);
        if ($db->rowCount() > 0) {
            throw new Exception('این کد معرف قبلاً توسط یک معرف استفاده شده است. لطفاً کد دیگری انتخاب کنید');
        }
    }
    
    // شروع تراکنش
    $db->beginTransaction();
    
    try {
        // آماده کردن کوئری بروزرسانی
        $updateFields = [
            'username' => $username,
            'name' => $name,
            'phone' => $phone,
            'role' => $role,
            'referralCode' => $referralCode,
            'id' => $managerId
        ];
        
        $updateQuery = "UPDATE users SET username = :username, name = :name, phone = :phone, role = :role, referral_code = :referralCode";
        
        // اگر رمز عبور جدید وارد شده، آن را اضافه کن
        if (!empty($password)) {
            if (strlen($password) < 8) {
                throw new Exception('رمز عبور باید حداقل 8 کاراکتر باشد');
            }
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $updateQuery .= ", password = :password";
            $updateFields['password'] = $hashedPassword;
        }
        
        $updateQuery .= " WHERE id = :id";
        
        // اجرای کوئری با مدیریت خطا
        try {
            $db->query($updateQuery, $updateFields);
        } catch (Exception $dbException) {
            // بررسی نوع خطا
            $errorMsg = $dbException->getMessage();
            if (strpos($errorMsg, 'Duplicate entry') !== false) {
                if (strpos($errorMsg, 'phone') !== false || strpos($errorMsg, 'username') !== false) {
                    throw new Exception('شماره تماس یا نام کاربری قبلاً استفاده شده است');
                } elseif (strpos($errorMsg, 'referral_code') !== false) {
                    throw new Exception('کد معرف قبلاً استفاده شده است');
                } else {
                    throw new Exception('داده تکراری: ' . $errorMsg);
                }
            } elseif (strpos($errorMsg, 'Data too long') !== false) {
                throw new Exception('یکی از فیلدها طولانی‌تر از حد مجاز است');
            } else {
                throw new Exception('خطا در به‌روزرسانی: ' . $errorMsg);
            }
        }
        
        // ثبت لاگ امنیتی
        try {
            if (class_exists('SecurityService')) {
                $securityService = new SecurityService();
                $securityService->logSecurityEvent(
                    'operator_updated',
                    'users',
                    $managerId,
                    null,
                    ['name' => $name, 'phone' => $phone, 'role' => $role],
                    'low',
                    'اپراتور بروزرسانی شد'
                );
            }
        } catch (Exception $e) {
            // خطا در ثبت لاگ نباید باعث شکست عملیات شود
            if (function_exists('Utils::logSystem')) {
                Utils::logSystem('خطا در ثبت لاگ امنیتی: ' . $e->getMessage(), 'security_error');
            }
        }
        
        $db->commit();
        
        $response['success'] = true;
        $response['message'] = 'اپراتور با موفقیت بروزرسانی شد';
        
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
    
} catch (Throwable $e) {
    $errorMessage = $e->getMessage();
    $response['message'] = $errorMessage;
    
    // لاگ کردن جزئیات خطا برای دیباگ
    if (function_exists('Utils::logSystem')) {
        $logData = [
            'error' => $errorMessage,
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'manager_id' => $_POST['manager_id'] ?? 'unknown',
            'name' => $_POST['name'] ?? 'unknown',
            'phone' => $_POST['phone'] ?? 'unknown',
            'trace' => $e->getTraceAsString()
        ];
        Utils::logSystem('edit_manager error: ' . json_encode($logData, JSON_UNESCAPED_UNICODE), 'error');
    }
} catch (Exception $e) {
    $errorMessage = $e->getMessage();
    $response['message'] = $errorMessage;
    
    // لاگ کردن جزئیات خطا برای دیباگ
    if (function_exists('Utils::logSystem')) {
        $logData = [
            'error' => $errorMessage,
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'manager_id' => $_POST['manager_id'] ?? 'unknown',
            'name' => $_POST['name'] ?? 'unknown',
            'phone' => $_POST['phone'] ?? 'unknown',
            'trace' => $e->getTraceAsString()
        ];
        Utils::logSystem('edit_manager error: ' . json_encode($logData, JSON_UNESCAPED_UNICODE), 'error');
    }
}

// پاک کردن output buffer و ارسال response
$buffer = ob_get_clean();
if (!empty($buffer)) { 
    if (function_exists('Utils::logSystem')) {
        Utils::logSystem('edit_manager stray output: ' . trim($buffer), 'error'); 
    }
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>
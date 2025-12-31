<?php
/**
 * صفحه ورود به سیستم مدیریت مشتری
 */
require_once 'config.php';

// اگر کاربر قبلاً وارد سیستم شده است، به داشبورد منتقل شود
if (isLoggedIn()) {
   redirect('index.php');
}

$error = '';

// بررسی ارسال فرم ورود
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // بررسی CSRF Token
    if (!isset($_POST['csrf_token']) || !Utils::validateCSRFToken($_POST['csrf_token'])) {
        $error = 'خطای امنیتی! لطفاً دوباره تلاش کنید.';
    } else {
        $username = Utils::sanitize(isset($_POST['username']) ? $_POST['username'] : '');
        $password = isset($_POST['password']) ? $_POST['password'] : '';
        
        // بررسی پر بودن فیلدها
        if (empty($username) || empty($password)) {
            $error = 'لطفاً نام کاربری و رمز عبور را وارد کنید.';
        } else {
            {
                // نرمال‌سازی ورودی (حذف فاصله‌ها و تبدیل اعداد فارسی/عربی به انگلیسی)
                $u_input = trim($username);
                $faDigits = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
                $enDigits = ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'];
                $u_norm = str_replace($faDigits, $enDigits, $u_input);
                $u_digits = preg_replace('/[^0-9]/', '', $u_norm);
                $u_last10 = strlen($u_digits) >= 10 ? substr($u_digits, -10) : $u_digits;

                // لاگ عیب‌یابی ورود
                Utils::logSystem("LOGIN_DEBUG: input=" . $u_input . ", digits=" . $u_digits, 'info');

                // تلاش اول: جستجو مستقیم بر اساس username/phone
                $db = Database::getInstance();
                $db->query(
                    "SELECT id, username, password, name, role, phone, email, is_active 
                     FROM users 
                     WHERE username = :u_name OR phone = :u_phone OR email = :u_email
                     LIMIT 1",
                    [
                        'u_name' => $u_input,
                        'u_phone' => $u_input,
                        'u_email' => $u_input
                    ]
                );
                $user = $db->getOne();

                // اگر پیدا نشد: جستجو با 10 رقم آخر و سپس تطبیق دقیق در PHP
                if (!$user && strlen($u_last10) >= 7) {
                    $db->query(
                        "SELECT id, username, password, name, role, phone, email, is_active 
                         FROM users 
                         WHERE phone LIKE :like_last10_phone OR email LIKE :like_last10_email
                         LIMIT 20",
                        [
                            'like_last10_phone' => '%' . $u_last10,
                            'like_last10_email' => '%' . $u_last10
                        ]
                    );
                    $candidates = $db->getAll();
                    foreach ($candidates as $cand) {
                        $p = (string)($cand['phone'] ?? '');
                        $p_norm = str_replace($faDigits, $enDigits, $p);
                        $p_digits = preg_replace('/[^0-9]/', '', $p_norm);
                        $p_last10 = strlen($p_digits) >= 10 ? substr($p_digits, -10) : $p_digits;
                        $e = (string)($cand['email'] ?? '');
                        $e_norm = str_replace($faDigits, $enDigits, $e);
                        $e_digits = preg_replace('/[^0-9]/', '', $e_norm);
                        $e_last10 = strlen($e_digits) >= 10 ? substr($e_digits, -10) : $e_digits;
                        if ($p_last10 === $u_last10 || $e_last10 === $u_last10) {
                            $user = $cand;
                            break;
                        }
                    }
                }
                if (!$user) {
                    Utils::logSystem("LOGIN_DEBUG: user_not_found for input=" . $u_input, 'info');
                } else {
                    $hashPrefix = isset($user['password']) ? substr($user['password'], 0, 4) : '';
                    $verifyHash = isset($user['password']) ? (password_verify($password, $user['password']) ? 'yes' : 'no') : 'no';
                    $plainMatch = isset($user['password']) && $user['password'] === $password ? 'yes' : 'no';
                    Utils::logSystem(
                        "LOGIN_DEBUG: user_found id={$user['id']} role={$user['role']} active=" . ($user['is_active'] ? '1' : '0') .
                        ", username={$user['username']} phone={$user['phone']} hash_prefix={$hashPrefix} verify={$verifyHash} plain={$plainMatch}",
                        'info', $user['id']
                    );
                }
                
                // بررسی فعال بودن کاربر
                if ($user && isset($user['is_active']) && !$user['is_active']) {
                    $error = 'حساب کاربری شما غیرفعال است.';
                } elseif ($user && password_verify($password, $user['password'])) {
                    // ورود موفق - پاک کردن تلاش‌های ناموفق
                    unset($_SESSION['login_attempts']);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['name'] = $user['name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['login_time'] = time();
                    
                    // هدایت بر اساس نقش
                    if ($user['role'] === 'manager' || $user['role'] === 'operator') {
                        redirect('Manager/manager/commission.php');
                    } else {
                        redirect('dashboard.php');
                    }
                } elseif ($user && !empty($user['password']) && $user['password'] === $password) {
                    // پسورد به صورت متنی ذخیره شده بود - مهاجرت به هش امن
                    $newHash = password_hash($password, PASSWORD_BCRYPT);
                    $db->query("UPDATE users SET password = :p WHERE id = :id", ['p' => $newHash, 'id' => $user['id']]);
                    
                    // ورود موفق پس از مهاجرت
                    unset($_SESSION['login_attempts']);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['name'] = $user['name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['login_time'] = time();
                    if ($user['role'] === 'manager' || $user['role'] === 'operator') {
                        redirect('Manager/manager/commission.php');
                    } else {
                        redirect('dashboard.php');
                    }
                } else {
                    $error = 'نام کاربری یا رمز عبور اشتباه است.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ورود به سیستم | <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo asset('assets/fontawesome/css/all.min.css'); ?>">
    <link rel="stylesheet" href="css/style.css">
    <style>
        /* Fallback styles in case external CSS doesn't load */
        .login-page {
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .login-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 3rem 2.5rem;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 420px;
        }
    </style>
</head>
<body>
    <div class="login-page">
        <div class="login-card">
            <div class="login-logo">
                <i class="fas fa-battery-three-quarters fa-3x text-primary"></i>
            </div>
            
            <h1 class="login-title">سیستم مدیریت مشتری</h1>
            <p class="login-subtitle">باطری سیار 1804</p>
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="<?php echo pageUrl('login'); ?>" data-validate>
                <input type="hidden" name="csrf_token" value="<?php echo Utils::generateCSRFToken(); ?>">
                <div class="form-group">
                    <label for="username" class="form-label">نام کاربری</label>
                    <div class="input-group">
                        <span class="input-group-icon"><i class="fas fa-user"></i></span>
                        <input type="text" id="username" name="username" class="form-control" placeholder="نام کاربری خود را وارد کنید" required autocomplete="username">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="password" class="form-label">رمز عبور</label>
                    <div class="input-group">
                        <span class="input-group-icon"><i class="fas fa-lock"></i></span>
                        <input type="password" id="password" name="password" class="form-control" placeholder="رمز عبور خود را وارد کنید" required autocomplete="current-password">
                    </div>
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fas fa-sign-in-alt"></i>
                        ورود به سیستم
                    </button>
                </div>
            </form>
            
            <div class="text-center mt-4 text-secondary">
                <small>
                    <i class="fas fa-shield-alt"></i>
                    سیستم امن و محافظت شده
                </small>
            </div>
        </div>
    </div>

    <script src="./js/script.js"></script>
</body>
</html>
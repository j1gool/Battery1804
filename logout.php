<?php
/**
 * صفحه خروج از سیستم
 */
require_once 'config.php';

// بررسی اینکه آیا کاربر وارد شده است
if (!isLoggedIn()) {
    redirect('login.php');
}

// لاگ کردن خروج کاربر
if (isset($_SESSION['username'])) {
    Utils::logSystem("User logged out: " . $_SESSION['username'], 'info');
}

// پاکسازی کامل session
$_SESSION = [];

// حذف cookie session
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// نابود کردن session
session_destroy();

// هدایت به صفحه لاگین
redirect('login.php');
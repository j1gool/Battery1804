<?php
// Include config for URL helpers
require_once 'config.php';

// بررسی اینکه آیا کاربر قبلاً وارد شده یا نه
if (isLoggedIn()) {
    // بررسی رول کاربر و هدایت به صفحه مناسب
    if ($_SESSION['role'] === 'manager') {
        redirect('Manager/manager/commission.php');
    } else {
        // کاربر لاگین کرده - نمایش داشبورد اصلی
        require_once 'dashboard.php';
    }
} else {
    redirect('login.php');
}
?>